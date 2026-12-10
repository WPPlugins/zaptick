<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Zaptick admin page: Forms tab, Settings tab and each form's screen.
 *
 * Nothing here calls Zaptick while a page is being shown, so every screen
 * opens instantly. Zaptick is only contacted when the user clicks a button
 * (Save & connect, Reload field list, Send test lead).
 */
class Zaptick_Admin {

	/** @var Zaptick_Form_Detector */
	private $detector;

	public function __construct( Zaptick_Form_Detector $detector ) {
		$this->detector = $detector;

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . ZAPTICK_PLUGIN_BASENAME, array( $this, 'action_links' ) );

		add_action( 'admin_post_zaptick_refresh_forms', array( $this, 'handle_refresh' ) );
		add_action( 'admin_post_zaptick_save_connection', array( $this, 'handle_save_connection' ) );
		add_action( 'admin_post_zaptick_test_connection', array( $this, 'handle_test_connection' ) );
		add_action( 'admin_post_zaptick_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_zaptick_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_zaptick_refresh_fields', array( $this, 'handle_refresh_fields' ) );
		add_action( 'admin_post_zaptick_import_fields', array( $this, 'handle_import_fields' ) );
	}

	public function register_menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon.
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1a9 9 0 1 0 0 18 9 9 0 0 0 0-18zm-1.2 13.1L4.6 9.9l1.4-1.4 2.8 2.8 5.2-5.2 1.4 1.4-6.6 6.6z"/></svg>'
		);
		add_menu_page(
			__( 'Zaptick', 'zaptick' ),
			__( 'Zaptick', 'zaptick' ),
			'manage_options',
			'zaptick',
			array( $this, 'render_page' ),
			$icon,
			58
		);
	}

	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_zaptick' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'zaptick-admin', ZAPTICK_PLUGIN_URL . 'assets/css/admin.css', array(), ZAPTICK_VERSION );
		wp_enqueue_script( 'zaptick-admin', ZAPTICK_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), ZAPTICK_VERSION, true );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'zaptick' ) . '</a>' );
		return $links;
	}

	/**
	 * @param array $args Query args.
	 * @return string
	 */
	private static function page_url( array $args = array() ) {
		$query = '';
		foreach ( $args as $k => $v ) {
			$query .= '&' . rawurlencode( $k ) . '=' . rawurlencode( (string) $v );
		}
		return admin_url( 'admin.php?page=zaptick' . $query );
	}

	/**
	 * @param array $args Query args.
	 */
	private static function redirect( array $args ) {
		wp_safe_redirect( self::page_url( $args ) );
		exit;
	}

	/**
	 * @param string $nonce_action Nonce action.
	 */
	private static function guard( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'zaptick' ) );
		}
		check_admin_referer( $nonce_action );
		self::allow_slow_reply();
	}

	/**
	 * Zaptick can take ~16 s to answer a request made with an API key: give
	 * buttons that wait on it enough time.
	 */
	private static function allow_slow_reply() {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 90 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- admin button waiting on a slow remote API.
		}
	}

	/**
	 * @param string $name POST field.
	 * @return string
	 */
	private static function posted( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller checks the nonce first.
		return isset( $_POST[ $name ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) ) : '';
	}

	// -------------------------------------------------------------------
	// Handlers
	// -------------------------------------------------------------------

	public function handle_refresh() {
		self::guard( 'zaptick_refresh_forms' );
		$this->detector->clear_cache();
		self::redirect( array( 'zaptick_notice' => 'refreshed' ) );
	}

	public function handle_connect() {
		self::guard( 'zaptick_connect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in guard().
		$url     = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( $_POST['target_url'] ) ) : '';
		$account = Zaptick_Account::connect( self::posted( 'api_key' ), $url, self::posted( 'header' ) );

		$notice = '' === $account['api_key'] ? 'disconnected' : $account['status'];
		self::redirect(
			array(
				'tab'            => 'settings',
				'zaptick_notice' => $notice,
			)
		);
	}

	public function handle_refresh_fields() {
		self::guard( 'zaptick_refresh_fields' );
		$account = Zaptick_Account::refresh_fields();
		$notice  = '' === $account['fields_error'] ? 'fields_loaded' : 'fields_' . $account['fields_error'];
		self::redirect(
			array(
				'tab'            => 'settings',
				'zaptick_notice' => $notice,
				'n'              => count( $account['fields'] ),
			)
		);
	}

	public function handle_import_fields() {
		self::guard( 'zaptick_import_fields' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in guard(); JSON is parsed and each value sanitized in Zaptick_Account.
		$text  = isset( $_POST['fields_json'] ) ? (string) wp_unslash( $_POST['fields_json'] ) : '';
		$count = Zaptick_Account::import_fields( $text );
		self::redirect(
			array(
				'tab'            => 'settings',
				'zaptick_notice' => false === $count ? 'fields_paste_failed' : 'fields_pasted',
				'n'              => (int) $count,
			)
		);
	}

	public function handle_save_settings() {
		self::guard( 'zaptick_save_settings' );

		// Keep raw input for the pixel field: the user may paste the whole <script> snippet.
		$raw_pixel   = isset( $_POST['pixel_id'] )
			? wp_kses( wp_unslash( $_POST['pixel_id'] ), array( 'script' => array( 'src' => true, 'async' => true ) ) )
			: '';
		$pixel_id    = Zaptick_Attribution::extract_pixel_id( $raw_pixel );
		$cookie_days = isset( $_POST['cookie_days'] ) ? max( 1, min( 730, (int) $_POST['cookie_days'] ) ) : 90;

		update_option(
			Zaptick_Attribution::SETTINGS_KEY,
			array(
				'pixel_id'    => $pixel_id,
				'cookie_days' => $cookie_days,
			),
			true
		);

		self::redirect(
			array(
				'tab'            => 'settings',
				'zaptick_notice' => ( '' !== trim( $raw_pixel ) && '' === $pixel_id ) ? 'pixel_invalid' : 'settings_saved',
			)
		);
	}

	public function handle_save_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'zaptick' ) );
		}
		// Nonce is verified on the next line; its action name includes this form ID.
		$unique_id = self::posted( 'unique_id' );
		check_admin_referer( 'zaptick_save_connection_' . $unique_id );
		if ( '' === $unique_id ) {
			wp_die( esc_html__( 'Missing form reference.', 'zaptick' ) );
		}

		// A form only keeps its own key when it differs from the site key.
		$account  = Zaptick_Account::get();
		$form_key = self::posted( 'form_api_key' );
		if ( $form_key === $account['api_key'] ) {
			$form_key = '';
		}

		$country = self::posted( 'default_country_code' );
		$fields  = isset( $_POST['zt_fields'] ) ? wp_unslash( $_POST['zt_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in from_post().
		$extra   = isset( $_POST['zt_extra'] ) ? wp_unslash( $_POST['zt_extra'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in extra_from_post().

		Zaptick_Connections::save(
			$unique_id,
			array(
				'schema'               => Zaptick_Field_Rows::SCHEMA,
				// Empty URL / header / key = use the site's Zaptick account (Settings).
				'target_url'           => '',
				'auth_header_name'     => '',
				'auth_header_value'    => $form_key,
				'default_country_code' => '' !== $country ? $country : '+91',
				'static_tags'          => self::posted( 'static_tags' ),
				'webinar_name'         => self::posted( 'webinar_name' ),
				'page_name'            => self::posted( 'page_name' ),
				'send_utm'             => ! empty( $_POST['send_utm'] ) ? 1 : 0,
				'active'               => ! empty( $_POST['active'] ) ? 1 : 0,
				'fields'               => Zaptick_Field_Rows::from_post( $fields ),
				'extra_fields'         => Zaptick_Field_Rows::extra_from_post( $extra ),
			)
		);

		self::redirect(
			array(
				'configure'      => $unique_id,
				'zaptick_notice' => 'saved',
			)
		);
	}

	public function handle_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'zaptick' ) );
		}
		// Nonce is verified on the next line; its action name includes this form ID.
		$unique_id = self::posted( 'unique_id' );
		check_admin_referer( 'zaptick_test_connection_' . $unique_id );
		self::allow_slow_reply();

		$connection = Zaptick_Connections::get( $unique_id );
		if ( $connection ) {
			// Fake values so a test doesn't depend on a real submission existing.
			$sample_fields = Zaptick_Field_Rows::is_current( $connection )
				? self::sample_fields( $connection )
				: self::sample_fields_legacy( $connection );

			// Sample ad-tracking values, so the test shows them arriving.
			$sample_attribution = array(
				'utm_source'   => 'facebook',
				'utm_medium'   => 'paid',
				'utm_campaign' => 'test-campaign',
				'utm_term'     => 'test-adset',
				'utm_content'  => 'test-ad',
				'fbclid'       => 'test_fbclid',
				'gclid'        => 'test_gclid',
				'ttclid'       => 'test_ttclid',
			);

			$payload = Zaptick_Payload_Builder::build( $connection, $sample_fields, $sample_attribution );
			Zaptick_Sender::send( $connection, $payload );
		}

		self::redirect(
			array(
				'configure'      => $unique_id,
				'zaptick_notice' => 'tested',
			)
		);
	}

	/**
	 * Sample answers for every field that sends something.
	 *
	 * @param array $connection Connection saved by 1.5.0+.
	 * @return array
	 */
	private static function sample_fields( array $connection ) {
		$by_role = array(
			'name'  => 'Test Lead',
			'email' => 'test@example.com',
			'phone' => '9876543210',
		);
		$out     = array();
		foreach ( Zaptick_Field_Rows::clean_rows( isset( $connection['fields'] ) ? $connection['fields'] : array() ) as $row ) {
			if ( '' === $row['send_as'] && ! $row['tag'] ) {
				continue;
			}
			$out[ $row['field'] ] = isset( $by_role[ $row['send_as'] ] )
				? $by_role[ $row['send_as'] ]
				: 'Sample ' . ( '' !== $row['key'] ? $row['key'] : $row['field'] );
		}
		foreach ( Zaptick_Field_Rows::clean_extra( isset( $connection['extra_fields'] ) ? $connection['extra_fields'] : array() ) as $extra ) {
			if ( ! isset( $out[ $extra['field'] ] ) ) {
				$out[ $extra['field'] ] = 'Sample ' . $extra['key'];
			}
		}
		return $out;
	}

	/**
	 * Sample answers for a connection saved by a version before 1.5.0.
	 *
	 * @param array $connection Old-format connection.
	 * @return array
	 */
	private static function sample_fields_legacy( array $connection ) {
		$mappings = isset( $connection['mappings'] ) && is_array( $connection['mappings'] ) ? $connection['mappings'] : array();
		$by_role  = array(
			'phone' => '9876543210',
			'email' => 'test@example.com',
			'name'  => 'Test Lead',
		);
		$out      = array();
		foreach ( $mappings as $key => $map ) {
			if ( isset( $map['mode'] ) && 'field' === $map['mode'] ) {
				$out[ $map['value'] ] = isset( $by_role[ $key ] ) ? $by_role[ $key ] : 'Sample ' . $key;
			}
		}
		if ( ! empty( $connection['custom_fields'] ) && is_array( $connection['custom_fields'] ) ) {
			foreach ( $connection['custom_fields'] as $row ) {
				if ( ! empty( $row['field'] ) && ! isset( $out[ $row['field'] ] ) ) {
					$out[ $row['field'] ] = 'Sample ' . ( ! empty( $row['key'] ) ? $row['key'] : $row['field'] );
				}
			}
		}
		return $out;
	}

	// -------------------------------------------------------------------
	// Page frame
	// -------------------------------------------------------------------

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- view selectors only.
		$configure_id = isset( $_GET['configure'] ) ? sanitize_text_field( wp_unslash( $_GET['configure'] ) ) : '';
		$tab          = isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ? 'settings' : 'forms';
		// phpcs:enable

		echo '<div class="wrap zaptick-wrap">';
		$this->render_header( '' === $configure_id ? $tab : '' );
		$this->render_notice();

		if ( '' !== $configure_id ) {
			$this->render_configure_view( $configure_id );
		} elseif ( 'settings' === $tab ) {
			$this->render_settings_view();
		} else {
			$this->render_forms_view();
		}
		echo '</div>';
	}

	/**
	 * Brand bar, account status and tabs.
	 *
	 * @param string $tab Current tab ('' on a form's screen).
	 */
	private function render_header( $tab ) {
		$a = Zaptick_Account::get();
		if ( '' === $a['api_key'] ) {
			$state = 'off';
			$text  = __( 'Not connected', 'zaptick' );
		} elseif ( 'bad_key' === $a['status'] ) {
			$state = 'bad';
			$text  = __( 'API key not accepted', 'zaptick' );
		} elseif ( 'connected' === $a['status'] ) {
			$state = 'ok';
			/* translators: %s: Zaptick account / business name. */
			$text = '' !== $a['account_name'] ? sprintf( __( 'Connected · %s', 'zaptick' ), $a['account_name'] ) : __( 'Connected', 'zaptick' );
		} else {
			$state = 'warn';
			$text  = __( 'API key saved', 'zaptick' );
		}
		?>
		<div class="zt-header">
			<div class="zt-brand">
				<span class="zt-logo" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
				<span class="zt-brand-name"><?php esc_html_e( 'Zaptick', 'zaptick' ); ?></span>
				<span class="zt-version"><?php echo esc_html( 'v' . ZAPTICK_VERSION ); ?></span>
			</div>
			<a class="zt-conn zt-conn-<?php echo esc_attr( $state ); ?>" href="<?php echo esc_url( self::page_url( array( 'tab' => 'settings' ) ) ); ?>"><?php echo esc_html( $text ); ?></a>
		</div>
		<h1 class="screen-reader-text"><?php esc_html_e( 'Zaptick', 'zaptick' ); ?></h1>
		<hr class="wp-header-end">
		<?php if ( '' !== $tab ) : ?>
			<nav class="nav-tab-wrapper zt-tabs">
				<a href="<?php echo esc_url( self::page_url() ); ?>" class="nav-tab <?php echo esc_attr( 'forms' === $tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Forms', 'zaptick' ); ?></a>
				<a href="<?php echo esc_url( self::page_url( array( 'tab' => 'settings' ) ) ); ?>" class="nav-tab <?php echo esc_attr( 'settings' === $tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Settings', 'zaptick' ); ?></a>
			</nav>
		<?php endif; ?>
		<?php
	}

	/**
	 * The message after an action (?zaptick_notice=...).
	 */
	private function render_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only flags.
		$code = isset( $_GET['zaptick_notice'] ) ? sanitize_key( wp_unslash( $_GET['zaptick_notice'] ) ) : '';
		$n    = isset( $_GET['n'] ) ? (int) $_GET['n'] : 0;
		// phpcs:enable
		if ( '' === $code ) {
			return;
		}
		$a = Zaptick_Account::get();

		$notices = array(
			'saved'               => array( 'success', __( 'Saved. Use "Send test lead" below to check it arrives in Zaptick.', 'zaptick' ) ),
			'tested'              => array( 'info', __( 'Test lead sent. The result is under Recent deliveries.', 'zaptick' ) ),
			'refreshed'           => array( 'success', __( 'Form list refreshed.', 'zaptick' ) ),
			'settings_saved'      => array( 'success', __( 'Tracking settings saved.', 'zaptick' ) ),
			'pixel_invalid'       => array( 'error', __( 'Could not find a Pixel ID in what you pasted. Paste either the ID or the full Zaptick Pixel snippet.', 'zaptick' ) ),
			'connected'           => array(
				'success',
				'' !== $a['account_name']
					/* translators: %s: Zaptick account / business name. */
					? sprintf( __( 'Connected to Zaptick (%s).', 'zaptick' ), $a['account_name'] )
					: __( 'Connected to Zaptick.', 'zaptick' ),
			),
			'bad_key'             => array( 'error', __( 'Zaptick did not accept this API key. Copy it again from your Zaptick API key settings and click Save & connect.', 'zaptick' ) ),
			'unverified'          => array( 'warning', __( 'API key saved, but Zaptick could not be reached to check it. Leads will still be sent with it.', 'zaptick' ) ),
			'disconnected'        => array( 'info', __( 'API key removed. Forms stop sending until a key is added.', 'zaptick' ) ),
			/* translators: %d: number of custom fields. */
			'fields_loaded'       => array( 'success', sprintf( _n( 'Loaded %d custom field from Zaptick.', 'Loaded %d custom fields from Zaptick.', $n, 'zaptick' ), $n ) ),
			'fields_not_allowed'  => array( 'warning', __( 'Zaptick does not let API keys read the field list yet. Add it once with the steps under Custom fields.', 'zaptick' ) ),
			'fields_failed'       => array( 'error', __( 'Could not reach Zaptick to load the field list. Try again in a minute.', 'zaptick' ) ),
			/* translators: %d: number of custom fields. */
			'fields_pasted'       => array( 'success', sprintf( _n( 'Saved %d custom field. Forms can now use it.', 'Saved %d custom fields. Forms can now use them.', $n, 'zaptick' ), $n ) ),
			'fields_paste_failed' => array( 'error', __( 'No fields were found in what you pasted. Open the field list page, select everything (Ctrl+A or Cmd+A), copy it and paste again.', 'zaptick' ) ),
		);
		if ( ! isset( $notices[ $code ] ) ) {
			return;
		}
		list( $type, $text ) = $notices[ $code ];
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	// -------------------------------------------------------------------
	// Forms tab
	// -------------------------------------------------------------------

	private function render_forms_view() {
		$all_forms   = $this->detector->get_all_forms();
		$detectors   = $this->detector->get_detectors();
		$connections = Zaptick_Connections::get_all();
		$last        = Zaptick_Logger::last_per_form();
		$refresh_url = wp_nonce_url( admin_url( 'admin-post.php?action=zaptick_refresh_forms' ), 'zaptick_refresh_forms' );
		?>
		<?php if ( ! Zaptick_Account::has_key() ) : ?>
			<div class="zt-callout zt-callout-warn">
				<div>
					<strong><?php esc_html_e( 'Connect your Zaptick account', 'zaptick' ); ?></strong>
					<p><?php esc_html_e( 'Add your API key once and every form on this site can send leads.', 'zaptick' ); ?></p>
				</div>
				<a class="button button-primary" href="<?php echo esc_url( self::page_url( array( 'tab' => 'settings' ) ) ); ?>"><?php esc_html_e( 'Go to Settings', 'zaptick' ); ?></a>
			</div>
		<?php endif; ?>

		<div class="zt-card zt-card-flush">
			<div class="zt-card-head">
				<div>
					<h2><?php esc_html_e( 'Your forms', 'zaptick' ); ?></h2>
					<p class="zt-muted"><?php esc_html_e( 'Choose a form to pick what it sends to Zaptick.', 'zaptick' ); ?></p>
				</div>
				<a class="button" href="<?php echo esc_url( $refresh_url ); ?>"><?php esc_html_e( 'Refresh list', 'zaptick' ); ?></a>
			</div>

			<p class="zt-sources">
				<span class="zt-muted"><?php esc_html_e( 'Form plugins:', 'zaptick' ); ?></span>
				<?php foreach ( $detectors as $d ) : ?>
					<span class="zt-chip <?php echo esc_attr( $d->is_active() ? 'zt-chip-on' : 'zt-chip-off' ); ?>" title="<?php echo esc_attr( $d->is_active() ? __( 'Active', 'zaptick' ) : __( 'Not active on this site', 'zaptick' ) ); ?>"><?php echo esc_html( $d->get_label() ); ?></span>
				<?php endforeach; ?>
			</p>

			<?php if ( empty( $all_forms ) ) : ?>
				<div class="zt-empty">
					<?php if ( empty( $this->detector->get_active_detectors() ) ) : ?>
						<?php esc_html_e( 'No supported form plugin is active on this site.', 'zaptick' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'No forms found yet. Create a form, then click "Refresh list".', 'zaptick' ); ?>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<table class="zt-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Form', 'zaptick' ); ?></th>
							<th><?php esc_html_e( 'Plugin', 'zaptick' ); ?></th>
							<th><?php esc_html_e( 'Status', 'zaptick' ); ?></th>
							<th><?php esc_html_e( 'Last lead', 'zaptick' ); ?></th>
							<th class="zt-col-action"><span class="screen-reader-text"><?php esc_html_e( 'Action', 'zaptick' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $all_forms as $form ) :
							$conn = isset( $connections[ $form['unique_id'] ] ) ? $connections[ $form['unique_id'] ] : null;
							$url  = self::page_url( array( 'configure' => $form['unique_id'] ) );
							$log  = isset( $last[ $form['unique_id'] ] ) ? $last[ $form['unique_id'] ] : null;
							?>
							<tr>
								<td>
									<a class="zt-form-title" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $form['title'] ); ?></a>
									<span class="zt-muted zt-small">#<?php echo esc_html( $form['id'] ); ?></span>
								</td>
								<td><?php echo esc_html( $form['source_label'] ); ?></td>
								<td>
									<?php if ( $conn && ! empty( $conn['active'] ) ) : ?>
										<span class="zt-badge zt-badge-on"><?php esc_html_e( 'Sending', 'zaptick' ); ?></span>
									<?php elseif ( $conn ) : ?>
										<span class="zt-badge zt-badge-off"><?php esc_html_e( 'Paused', 'zaptick' ); ?></span>
									<?php else : ?>
										<span class="zt-badge zt-badge-new"><?php esc_html_e( 'Not set up', 'zaptick' ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php self::render_last_lead( $log ); ?></td>
								<td class="zt-col-action">
									<a class="button <?php echo esc_attr( $conn ? '' : 'button-primary' ); ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $conn ? __( 'Edit', 'zaptick' ) : __( 'Set up', 'zaptick' ) ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * "Sent · 5 mins ago" / "Failed (401) · 2 hours ago" / "—".
	 *
	 * @param array|null $log Last log row.
	 */
	private static function render_last_lead( $log ) {
		if ( empty( $log ) ) {
			echo '<span class="zt-muted">—</span>';
			return;
		}
		$code = (int) $log['response_code'];
		$ok   = $code >= 200 && $code < 300;
		$when = self::time_ago( $log['created_at'] );
		echo '<span class="zt-result ' . esc_attr( $ok ? 'zt-result-ok' : 'zt-result-bad' ) . '" title="' . esc_attr( $log['created_at'] ) . '">';
		echo esc_html(
			$ok
				/* translators: %s: time ago, e.g. "5 mins ago". */
				? sprintf( __( 'Sent · %s', 'zaptick' ), $when )
				/* translators: 1: HTTP status or "no response", 2: time ago. */
				: sprintf( __( 'Failed (%1$s) · %2$s', 'zaptick' ), $code ? $code : __( 'no response', 'zaptick' ), $when )
		);
		echo '</span>';
	}

	/**
	 * @param string $mysql_time Local time as stored in the log.
	 * @return string
	 */
	private static function time_ago( $mysql_time ) {
		$then = strtotime( (string) $mysql_time );
		if ( ! $then ) {
			return (string) $mysql_time;
		}
		/* translators: %s: human time difference, e.g. "5 mins". */
		return sprintf( __( '%s ago', 'zaptick' ), human_time_diff( $then, (int) current_time( 'timestamp' ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- log times are stored in local time.
	}

	// -------------------------------------------------------------------
	// Settings tab
	// -------------------------------------------------------------------

	private function render_settings_view() {
		$a        = Zaptick_Account::get();
		$tracking = Zaptick_Attribution::get_settings();
		$fields   = $a['fields'];
		?>
		<div class="zt-card">
			<h2><?php esc_html_e( 'Zaptick account', 'zaptick' ); ?></h2>
			<p class="zt-muted"><?php esc_html_e( 'One API key is used for every form on this site.', 'zaptick' ); ?></p>

			<?php if ( '' !== $a['api_key'] ) : ?>
				<p class="zt-status zt-status-<?php echo esc_attr( 'connected' === $a['status'] ? 'ok' : ( 'bad_key' === $a['status'] ? 'bad' : 'warn' ) ); ?>">
					<?php
					if ( 'connected' === $a['status'] ) {
						echo esc_html(
							'' !== $a['account_name']
								/* translators: %s: Zaptick account / business name. */
								? sprintf( __( 'Connected to %s', 'zaptick' ), $a['account_name'] )
								: __( 'Connected to Zaptick', 'zaptick' )
						);
					} elseif ( 'bad_key' === $a['status'] ) {
						esc_html_e( 'Zaptick did not accept this API key.', 'zaptick' );
					} else {
						esc_html_e( 'API key saved. Click "Save & connect" to check it with Zaptick.', 'zaptick' );
					}
					?>
				</p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'zaptick_connect' ); ?>
				<input type="hidden" name="action" value="zaptick_connect">
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="zt-api-key"><?php esc_html_e( 'API key', 'zaptick' ); ?></label></th>
						<td>
							<input type="password" id="zt-api-key" name="api_key" class="regular-text code" value="<?php echo esc_attr( $a['api_key'] ); ?>" autocomplete="off" spellcheck="false" placeholder="zaptick_live_…">
							<button type="button" class="button zt-reveal" data-target="zt-api-key" data-show="<?php esc_attr_e( 'Show', 'zaptick' ); ?>" data-hide="<?php esc_attr_e( 'Hide', 'zaptick' ); ?>"><?php esc_html_e( 'Show', 'zaptick' ); ?></button>
							<p class="description"><?php esc_html_e( 'Create or copy it in Zaptick under API Keys (developer settings). Clear the box and save to disconnect.', 'zaptick' ); ?></p>
						</td>
					</tr>
				</table>
				<details class="zt-advanced">
					<summary><?php esc_html_e( 'Advanced', 'zaptick' ); ?></summary>
					<table class="form-table" role="presentation">
						<tr>
							<th><label for="zt-target-url"><?php esc_html_e( 'API URL', 'zaptick' ); ?></label></th>
							<td><input type="url" id="zt-target-url" name="target_url" class="regular-text code" value="<?php echo esc_attr( $a['target_url'] ); ?>"></td>
						</tr>
						<tr>
							<th><label for="zt-header"><?php esc_html_e( 'API key header', 'zaptick' ); ?></label></th>
							<td><input type="text" id="zt-header" name="header" class="regular-text code" value="<?php echo esc_attr( $a['header'] ); ?>"></td>
						</tr>
					</table>
				</details>
				<p><button type="submit" class="button button-primary" data-busy="<?php esc_attr_e( 'Checking with Zaptick…', 'zaptick' ); ?>"><?php esc_html_e( 'Save & connect', 'zaptick' ); ?></button> <span class="zt-muted zt-small"><?php esc_html_e( 'Zaptick can take up to 20 seconds to answer.', 'zaptick' ); ?></span></p>
			</form>
		</div>

		<div class="zt-card">
			<h2><?php esc_html_e( 'Custom fields', 'zaptick' ); ?></h2>
			<p class="zt-muted"><?php esc_html_e( 'Your Zaptick contact fields, offered by name on every form. Add new ones in Zaptick → Settings → Contact fields, then update the list here.', 'zaptick' ); ?></p>

			<?php if ( ! empty( $fields ) ) : ?>
				<p class="zt-status zt-status-ok">
					<?php
					$when = $a['fields_at'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $a['fields_at'] ) : '';
					echo esc_html(
						'pasted' === $a['fields_source']
							/* translators: 1: number of fields, 2: date. */
							? sprintf( _n( '%1$d field · added %2$s', '%1$d fields · added %2$s', count( $fields ), 'zaptick' ), count( $fields ), $when )
							/* translators: 1: number of fields, 2: date. */
							: sprintf( _n( '%1$d field · loaded from Zaptick %2$s', '%1$d fields · loaded from Zaptick %2$s', count( $fields ), 'zaptick' ), count( $fields ), $when )
					);
					?>
				</p>
				<ul class="zt-field-list">
					<?php foreach ( $fields as $f ) : ?>
						<li title="<?php echo esc_attr( $f['key'] ); ?>"><?php echo esc_html( $f['name'] ); ?> <code><?php echo esc_html( $f['key'] ); ?></code></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( '' !== $a['api_key'] && 'not_allowed' !== $a['fields_error'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="zt-inline-form">
					<?php wp_nonce_field( 'zaptick_refresh_fields' ); ?>
					<input type="hidden" name="action" value="zaptick_refresh_fields">
					<button type="submit" class="button" data-busy="<?php esc_attr_e( 'Loading…', 'zaptick' ); ?>"><?php esc_html_e( 'Reload from Zaptick', 'zaptick' ); ?></button>
				</form>
			<?php endif; ?>

			<?php
			$paste_open = empty( $fields );
			if ( $paste_open && 'failed' === $a['fields_error'] ) {
				echo '<p class="zt-status zt-status-warn">' . esc_html__( 'Zaptick could not be reached to load the list. Try "Reload from Zaptick" again, or add it with the steps below.', 'zaptick' ) . '</p>';
			} elseif ( $paste_open && 'not_allowed' === $a['fields_error'] ) {
				echo '<p class="zt-status zt-status-warn">' . esc_html__( 'Zaptick does not let API keys read the field list yet (it answers 401), so add the list once with these steps. Leads are not affected.', 'zaptick' ) . '</p>';
			}
			?>
			<details class="zt-paste" <?php echo $paste_open ? 'open' : ''; ?>>
				<summary><?php echo esc_html( empty( $fields ) ? __( 'Add your field list', 'zaptick' ) : __( 'Update the list by pasting', 'zaptick' ) ); ?></summary>
				<ol class="zt-steps">
					<li>
						<a class="button" href="<?php echo esc_url( Zaptick_Account::fields_page_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open your field list on Zaptick ↗', 'zaptick' ); ?></a>
						<span class="zt-muted"><?php esc_html_e( 'You need to be logged in to Zaptick in this browser.', 'zaptick' ); ?></span>
					</li>
					<li><?php esc_html_e( 'On that page press Ctrl+A (Cmd+A on Mac), then copy.', 'zaptick' ); ?></li>
					<li><?php esc_html_e( 'Paste it below and click "Save field list".', 'zaptick' ); ?></li>
				</ol>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'zaptick_import_fields' ); ?>
					<input type="hidden" name="action" value="zaptick_import_fields">
					<textarea name="fields_json" class="zt-paste-box" rows="4" spellcheck="false" placeholder='{"success":true,"fields":[ … ]}' aria-label="<?php esc_attr_e( 'Field list from Zaptick', 'zaptick' ); ?>"></textarea>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save field list', 'zaptick' ); ?></button></p>
				</form>
			</details>
		</div>

		<div class="zt-card">
			<h2><?php esc_html_e( 'Ad tracking', 'zaptick' ); ?></h2>
			<p class="zt-muted"><?php esc_html_e( 'UTMs and click IDs are remembered from the visitor\'s ad link and sent with their lead.', 'zaptick' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'zaptick_save_settings' ); ?>
				<input type="hidden" name="action" value="zaptick_save_settings">
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="zaptick_cookie_days"><?php esc_html_e( 'Remember for', 'zaptick' ); ?></label></th>
						<td>
							<input type="number" min="1" max="730" id="zaptick_cookie_days" name="cookie_days" class="small-text" value="<?php echo esc_attr( $tracking['cookie_days'] ); ?>"> <?php esc_html_e( 'days', 'zaptick' ); ?>
							<p class="description"><?php esc_html_e( 'A visitor who comes back later and submits a form is still credited to the ad.', 'zaptick' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="zaptick_pixel_id"><?php esc_html_e( 'Zaptick Pixel ID', 'zaptick' ); ?></label></th>
						<td>
							<input type="text" id="zaptick_pixel_id" name="pixel_id" class="regular-text code" value="<?php echo esc_attr( $tracking['pixel_id'] ); ?>" placeholder="6aedcb10e638366f63e2e782">
							<p class="description"><?php esc_html_e( 'Optional. The ID or the whole snippet from Zaptick → Leads → Integrations → Install pixel. Leave empty if the pixel is already on the site.', 'zaptick' ); ?></p>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save tracking settings', 'zaptick' ); ?></button></p>
			</form>
		</div>

		<p class="zt-muted zt-small">
			<?php
			printf(
				/* translators: 1: Zaptick terms URL, 2: Zaptick privacy policy URL. */
				wp_kses_post( __( 'This plugin sends the form submissions you connect to the Zaptick service (zaptick.io). See the <a href="%1$s" target="_blank" rel="noopener">Terms of Service</a> and <a href="%2$s" target="_blank" rel="noopener">Privacy Policy</a>.', 'zaptick' ) ),
				esc_url( 'https://zaptick.io/terms' ),
				esc_url( 'https://zaptick.io/privacy' )
			);
			?>
		</p>
		<?php
	}

	// -------------------------------------------------------------------
	// A form's screen
	// -------------------------------------------------------------------

	private function render_configure_view( $unique_id ) {
		$parts = explode( ':', $unique_id, 2 );
		if ( count( $parts ) !== 2 ) {
			echo '<p>' . esc_html__( 'Invalid form reference.', 'zaptick' ) . '</p>';
			return;
		}
		list( $source, $form_id ) = $parts;

		$detectors = $this->detector->get_detectors();
		if ( empty( $detectors[ $source ] ) ) {
			echo '<p>' . esc_html__( 'Unknown form source.', 'zaptick' ) . '</p>';
			return;
		}
		$source_detector = $detectors[ $source ];

		$title = $unique_id;
		foreach ( $this->detector->get_all_forms() as $f ) {
			if ( $f['unique_id'] === $unique_id ) {
				$title = $f['title'];
				break;
			}
		}

		$account        = Zaptick_Account::get();
		$fields         = $source_detector->get_fields( $form_id );
		$connection_raw = Zaptick_Connections::get( $unique_id );
		$connection     = is_array( $connection_raw ) ? $connection_raw : array();
		$is_new         = empty( $connection_raw );

		$form_key             = isset( $connection['auth_header_value'] ) && $connection['auth_header_value'] !== $account['api_key'] ? (string) $connection['auth_header_value'] : '';
		$default_country_code = ! empty( $connection['default_country_code'] ) ? $connection['default_country_code'] : '+91';
		$static_tags          = isset( $connection['static_tags'] ) ? $connection['static_tags'] : 'website-lead';
		$active               = $is_new || ! empty( $connection['active'] );
		$extras               = Zaptick_Field_Rows::settings( $connection );
		$rows                 = Zaptick_Field_Rows::for_screen( $fields, $connection, $account['fields'] );
		$menu                 = Zaptick_Field_Rows::menu( $account['fields'] );
		$extra_rows           = Zaptick_Field_Rows::clean_extra( isset( $connection['extra_fields'] ) ? $connection['extra_fields'] : array() );
		$settings_url         = self::page_url( array( 'tab' => 'settings' ) );
		?>
		<a class="zt-back" href="<?php echo esc_url( self::page_url() ); ?>">← <?php esc_html_e( 'All forms', 'zaptick' ); ?></a>
		<div class="zt-page-title">
			<h2><?php echo esc_html( $title ); ?></h2>
			<span class="zt-muted">
				<?php
				/* translators: 1: form plugin name, 2: form ID. */
				echo esc_html( sprintf( __( '%1$s · form #%2$s', 'zaptick' ), $source_detector->get_label(), $form_id ) );
				?>
			</span>
			<?php if ( $is_new ) : ?>
				<span class="zt-badge zt-badge-new"><?php esc_html_e( 'Not set up', 'zaptick' ); ?></span>
			<?php elseif ( ! empty( $connection['active'] ) ) : ?>
				<span class="zt-badge zt-badge-on"><?php esc_html_e( 'Sending', 'zaptick' ); ?></span>
			<?php else : ?>
				<span class="zt-badge zt-badge-off"><?php esc_html_e( 'Paused', 'zaptick' ); ?></span>
			<?php endif; ?>
		</div>

		<?php if ( '' === $account['api_key'] && '' === $form_key ) : ?>
			<div class="zt-callout zt-callout-warn">
				<div>
					<strong><?php esc_html_e( 'Zaptick is not connected yet', 'zaptick' ); ?></strong>
					<p><?php esc_html_e( 'Add your API key in Settings, otherwise leads from this form cannot be sent.', 'zaptick' ); ?></p>
				</div>
				<a class="button button-primary" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Go to Settings', 'zaptick' ); ?></a>
			</div>
		<?php endif; ?>
		<?php if ( ! $is_new && ! Zaptick_Field_Rows::is_current( $connection ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'This form was set up with an older version of the plugin. Your choices have been copied below — check them and click Save. Until then the form keeps sending exactly as before.', 'zaptick' ); ?></p></div>
		<?php endif; ?>
		<?php if ( empty( $fields ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'No fields were found on this form. Add at least one field to the form, then reload this page.', 'zaptick' ); ?></p></div>
		<?php endif; ?>

		<form id="zt-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'zaptick_save_connection_' . $unique_id ); ?>
			<input type="hidden" name="action" value="zaptick_save_connection">
			<input type="hidden" name="unique_id" value="<?php echo esc_attr( $unique_id ); ?>">

			<div class="zt-card">
				<h2><span class="zt-step">1</span> <?php esc_html_e( 'Lead details', 'zaptick' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th><?php esc_html_e( 'Send leads', 'zaptick' ); ?></th>
						<td>
							<label class="zt-switch">
								<input type="checkbox" name="active" value="1" <?php checked( $active ); ?>>
								<span class="zt-switch-ui" aria-hidden="true"></span>
								<?php esc_html_e( 'Send this form\'s submissions to Zaptick', 'zaptick' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="zaptick_static_tags"><?php esc_html_e( 'Tags for every lead', 'zaptick' ); ?></label></th>
						<td>
							<input type="text" id="zaptick_static_tags" name="static_tags" class="regular-text" value="<?php echo esc_attr( $static_tags ); ?>">
							<p class="description"><?php esc_html_e( 'Comma-separated, e.g. website-lead, IIM_IPM_BT', 'zaptick' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="zaptick_webinar_name"><?php esc_html_e( 'Webinar / batch name', 'zaptick' ); ?></label></th>
						<td>
							<input type="text" id="zaptick_webinar_name" name="webinar_name" class="regular-text" value="<?php echo esc_attr( $extras['webinar_name'] ); ?>">
							<p class="description"><?php esc_html_e( 'Optional.', 'zaptick' ); ?></p>
						</td>
					</tr>
				</table>
				<details class="zt-advanced">
					<summary><?php esc_html_e( 'Advanced', 'zaptick' ); ?></summary>
					<table class="form-table" role="presentation">
						<tr>
							<th><label for="zaptick_default_country_code"><?php esc_html_e( 'Default country code', 'zaptick' ); ?></label></th>
							<td>
								<input type="text" id="zaptick_default_country_code" name="default_country_code" class="small-text code" value="<?php echo esc_attr( $default_country_code ); ?>">
								<p class="description"><?php esc_html_e( 'Added to phone numbers typed without one.', 'zaptick' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><label for="zaptick_page_name"><?php esc_html_e( 'Page name', 'zaptick' ); ?></label></th>
							<td>
								<input type="text" id="zaptick_page_name" name="page_name" class="regular-text" value="<?php echo esc_attr( $extras['page_name'] ); ?>">
								<p class="description"><?php esc_html_e( 'Optional. Sent as the custom field "page".', 'zaptick' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><label for="zaptick_form_api_key"><?php esc_html_e( 'API key for this form', 'zaptick' ); ?></label></th>
							<td>
								<input type="password" id="zaptick_form_api_key" name="form_api_key" class="regular-text code" value="<?php echo esc_attr( $form_key ); ?>" autocomplete="off" placeholder="<?php esc_attr_e( 'Uses the key in Settings', 'zaptick' ); ?>">
								<p class="description"><?php esc_html_e( 'Only if this form sends to a different Zaptick account.', 'zaptick' ); ?></p>
							</td>
						</tr>
					</table>
				</details>
			</div>

			<div class="zt-card">
				<h2><span class="zt-step">2</span> <?php esc_html_e( 'Form fields → Zaptick', 'zaptick' ); ?></h2>
				<p class="zt-muted"><?php esc_html_e( 'Choose where each answer goes. Tick "Tag" to also add the answer as a tag on the contact.', 'zaptick' ); ?></p>
				<?php if ( ! empty( $account['fields'] ) ) : ?>
					<p class="zt-status zt-status-ok">
						<?php
						/* translators: %d: number of custom fields. */
						echo esc_html( sprintf( _n( 'Showing your %d Zaptick custom field.', 'Showing your %d Zaptick custom fields.', count( $account['fields'] ), 'zaptick' ), count( $account['fields'] ) ) );
						?>
						<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Manage', 'zaptick' ); ?></a>
					</p>
				<?php else : ?>
					<p class="zt-status zt-status-warn">
						<?php esc_html_e( 'Add your Zaptick custom field list in Settings to pick fields by name. Until then, choose "Custom field" and type the key.', 'zaptick' ); ?>
						<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Open Settings', 'zaptick' ); ?></a>
					</p>
				<?php endif; ?>

				<?php if ( ! empty( $rows ) ) : ?>
					<table class="zt-table zt-fields-table">
						<thead>
							<tr>
								<th class="zt-col-field"><?php esc_html_e( 'Form field', 'zaptick' ); ?></th>
								<th class="zt-col-send"><?php esc_html_e( 'Send to Zaptick as', 'zaptick' ); ?></th>
								<th class="zt-col-tag"><?php esc_html_e( 'Tag', 'zaptick' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $i => $row ) : ?>
								<tr class="<?php echo esc_attr( '' === $row['send_as'] && ! $row['tag'] ? 'zt-row-off' : '' ); ?>">
									<td class="zt-col-field">
										<strong><?php echo esc_html( $row['label'] ); ?></strong>
										<span class="zt-field-key"><?php echo esc_html( $row['field'] ); ?></span>
										<input type="hidden" name="zt_fields[<?php echo (int) $i; ?>][field]" value="<?php echo esc_attr( $row['field'] ); ?>">
										<input type="hidden" name="zt_fields[<?php echo (int) $i; ?>][tag_label]" value="<?php echo esc_attr( $row['tag_label'] ); ?>">
									</td>
									<td class="zt-col-send">
										<select class="zt-send-as" name="zt_fields[<?php echo (int) $i; ?>][send_as]" aria-label="<?php esc_attr_e( 'Send to Zaptick as', 'zaptick' ); ?>">
											<?php foreach ( $menu as $group => $options ) : ?>
												<?php if ( '' !== $group ) : ?>
													<optgroup label="<?php echo esc_attr( $group ); ?>">
												<?php endif; ?>
												<?php foreach ( $options as $value => $label ) : ?>
													<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $row['pick'], $value ); ?>><?php echo esc_html( $label ); ?></option>
												<?php endforeach; ?>
												<?php if ( '' !== $group ) : ?>
													</optgroup>
												<?php endif; ?>
											<?php endforeach; ?>
										</select>
										<input type="text"
											class="code zt-cf-key"
											name="zt_fields[<?php echo (int) $i; ?>][key]"
											value="<?php echo esc_attr( $row['key'] ); ?>"
											data-suggest="<?php echo esc_attr( $row['suggest'] ); ?>"
											placeholder="<?php esc_attr_e( 'zaptick_field_key', 'zaptick' ); ?>"
											aria-label="<?php esc_attr_e( 'Zaptick custom field key', 'zaptick' ); ?>"
											style="<?php echo esc_attr( 'custom' === $row['pick'] ? '' : 'display:none;' ); ?>">
										<?php if ( $row['missing'] ) : ?>
											<span class="zt-cf-missing"><?php esc_html_e( 'Not found in your Zaptick custom fields', 'zaptick' ); ?></span>
										<?php endif; ?>
									</td>
									<td class="zt-col-tag">
										<label>
											<input type="checkbox" name="zt_fields[<?php echo (int) $i; ?>][tag]" value="1" <?php checked( (bool) $row['tag'] ); ?>>
											<?php esc_html_e( 'Tag', 'zaptick' ); ?>
										</label>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<?php $this->render_extra_fields( $fields, $extra_rows, $account['fields'] ); ?>

				<div class="zt-tracking">
					<label class="zt-switch">
						<input type="checkbox" name="send_utm" value="1" <?php checked( (bool) $extras['send_utm'] ); ?>>
						<span class="zt-switch-ui" aria-hidden="true"></span>
						<strong><?php esc_html_e( 'Send ad tracking', 'zaptick' ); ?></strong>
					</label>
					<p class="zt-muted"><?php esc_html_e( 'UTM source, medium, campaign, term and content, Facebook / Google / TikTok click IDs, and any other utm_… field on the form (utm_id, utm_adset_id, …). Sent as custom fields with the same names.', 'zaptick' ); ?></p>
				</div>
			</div>
		</form>

		<?php if ( ! $is_new ) : ?>
			<form id="zt-test-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'zaptick_test_connection_' . $unique_id ); ?>
				<input type="hidden" name="action" value="zaptick_test_connection">
				<input type="hidden" name="unique_id" value="<?php echo esc_attr( $unique_id ); ?>">
			</form>
		<?php endif; ?>

		<div class="zt-actions">
			<button type="submit" form="zt-form" class="button button-primary button-large"><?php esc_html_e( 'Save changes', 'zaptick' ); ?></button>
			<?php if ( ! $is_new ) : ?>
				<button type="submit" form="zt-test-form" class="button button-large" data-busy="<?php esc_attr_e( 'Sending…', 'zaptick' ); ?>"><?php esc_html_e( 'Send test lead', 'zaptick' ); ?></button>
				<span class="zt-muted"><?php esc_html_e( 'Sends sample answers using the saved settings.', 'zaptick' ); ?></span>
			<?php endif; ?>
		</div>

		<?php if ( ! $is_new ) : ?>
			<?php $this->render_deliveries( $unique_id ); ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * "+ Add custom field": rows of a Zaptick key typed by hand and the form
	 * field whose answer fills it.
	 *
	 * @param array   $fields         Detected form fields.
	 * @param array[] $extra_rows     Saved rows (key, field).
	 * @param array[] $account_fields Zaptick custom fields known in Settings (for suggestions).
	 */
	private function render_extra_fields( array $fields, array $extra_rows, array $account_fields ) {
		$options = array();
		foreach ( $fields as $f ) {
			$options[ (string) $f['key'] ] = (string) $f['label'];
		}
		?>
		<div class="zt-extra">
			<h3><?php esc_html_e( 'Extra custom fields', 'zaptick' ); ?></h3>
			<p class="zt-muted"><?php esc_html_e( 'Type the key of a Zaptick custom field and choose the form field whose answer goes into it.', 'zaptick' ); ?></p>
			<table class="zt-table zt-extra-table" <?php echo empty( $extra_rows ) ? 'hidden' : ''; ?>>
				<thead>
					<tr>
						<th><?php esc_html_e( 'Zaptick field key', 'zaptick' ); ?></th>
						<th><?php esc_html_e( 'Value from form field', 'zaptick' ); ?></th>
						<th class="zt-col-remove"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'zaptick' ); ?></span></th>
					</tr>
				</thead>
				<tbody class="zt-extra-rows" data-next="<?php echo (int) count( $extra_rows ); ?>">
					<?php
					foreach ( $extra_rows as $i => $extra ) {
						$this->render_extra_row( (string) $i, $extra['key'], $extra['field'], $options );
					}
					?>
				</tbody>
			</table>
			<button type="button" class="button zt-extra-add">+ <?php esc_html_e( 'Add custom field', 'zaptick' ); ?></button>
			<template id="zt-extra-template">
				<?php $this->render_extra_row( '__i__', '', '', $options ); ?>
			</template>
			<?php if ( ! empty( $account_fields ) ) : ?>
				<datalist id="zt-key-list">
					<?php foreach ( $account_fields as $af ) : ?>
						<option value="<?php echo esc_attr( $af['key'] ); ?>"><?php echo esc_html( $af['name'] ); ?></option>
					<?php endforeach; ?>
				</datalist>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One "+ Add custom field" row.
	 *
	 * @param string $i       Row index ('__i__' in the template).
	 * @param string $key     Zaptick key.
	 * @param string $field   Selected form field.
	 * @param array  $options Form fields: key => label.
	 */
	private function render_extra_row( $i, $key, $field, array $options ) {
		if ( '' !== $field && ! isset( $options[ $field ] ) ) {
			/* translators: %s: form field key. */
			$options[ $field ] = sprintf( __( '%s (no longer on the form)', 'zaptick' ), $field );
		}
		?>
		<tr>
			<td>
				<input type="text"
					class="code zt-extra-key"
					name="zt_extra[<?php echo esc_attr( $i ); ?>][key]"
					value="<?php echo esc_attr( $key ); ?>"
					list="zt-key-list"
					placeholder="<?php esc_attr_e( 'e.g. your_city', 'zaptick' ); ?>"
					aria-label="<?php esc_attr_e( 'Zaptick field key', 'zaptick' ); ?>">
			</td>
			<td>
				<select class="zt-extra-field" name="zt_extra[<?php echo esc_attr( $i ); ?>][field]" aria-label="<?php esc_attr_e( 'Value from form field', 'zaptick' ); ?>">
					<option value=""><?php esc_html_e( '— Choose a form field —', 'zaptick' ); ?></option>
					<?php foreach ( $options as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $field, (string) $value ); ?>><?php echo esc_html( $label . ' (' . $value . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td class="zt-col-remove">
				<button type="button" class="button-link zt-extra-remove" aria-label="<?php esc_attr_e( 'Remove this custom field', 'zaptick' ); ?>">✕</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Recent deliveries of one form.
	 *
	 * @param string $unique_id Form.
	 */
	private function render_deliveries( $unique_id ) {
		$logs = Zaptick_Logger::get_recent( $unique_id, 10 );
		?>
		<div class="zt-card zt-card-flush">
			<div class="zt-card-head">
				<div>
					<h2><?php esc_html_e( 'Recent deliveries', 'zaptick' ); ?></h2>
					<p class="zt-muted"><?php esc_html_e( 'The last 10 leads this form sent, with Zaptick\'s reply.', 'zaptick' ); ?></p>
				</div>
			</div>
			<?php if ( empty( $logs ) ) : ?>
				<div class="zt-empty"><?php esc_html_e( 'No leads sent yet.', 'zaptick' ); ?></div>
			<?php else : ?>
				<table class="zt-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'When', 'zaptick' ); ?></th>
							<th><?php esc_html_e( 'Result', 'zaptick' ); ?></th>
							<th><?php esc_html_e( 'Lead', 'zaptick' ); ?></th>
							<th><?php esc_html_e( 'Details', 'zaptick' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $logs as $log ) :
							$code = (int) $log['response_code'];
							$ok   = $code >= 200 && $code < 300;
							$sent = json_decode( (string) $log['request_body'], true );
							$sent = is_array( $sent ) ? $sent : array();
							$who  = implode( ' · ', array_filter( array( isset( $sent['name'] ) ? $sent['name'] : '', isset( $sent['phone'] ) ? $sent['phone'] : '' ) ) );
							$resp = json_decode( (string) $log['response_body'], true );
							?>
							<tr>
								<td title="<?php echo esc_attr( $log['created_at'] ); ?>"><?php echo esc_html( self::time_ago( $log['created_at'] ) ); ?></td>
								<td>
									<span class="zt-badge <?php echo esc_attr( $ok ? 'zt-badge-on' : 'zt-badge-bad' ); ?>">
										<?php
										echo esc_html(
											$ok
												/* translators: %d: HTTP status. */
												? sprintf( __( 'Sent (%d)', 'zaptick' ), $code )
												/* translators: %s: HTTP status or "no response". */
												: sprintf( __( 'Failed (%s)', 'zaptick' ), $code ? $code : __( 'no response', 'zaptick' ) )
										);
										?>
									</span>
								</td>
								<td><?php echo esc_html( '' !== $who ? $who : '—' ); ?></td>
								<td>
									<details class="zt-log">
										<summary><?php esc_html_e( 'View', 'zaptick' ); ?></summary>
										<strong><?php esc_html_e( 'Sent', 'zaptick' ); ?></strong>
										<pre><?php echo esc_html( $sent ? wp_json_encode( $sent, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : (string) $log['request_body'] ); ?></pre>
										<strong><?php esc_html_e( 'Zaptick replied', 'zaptick' ); ?></strong>
										<pre><?php echo esc_html( is_array( $resp ) ? wp_json_encode( $resp, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : (string) $log['response_body'] ); ?></pre>
									</details>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
