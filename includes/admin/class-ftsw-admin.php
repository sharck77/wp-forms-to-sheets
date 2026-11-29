<?php
/**
 * Admin UI: settings, logs, test delivery, and notices.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Admin
 */
class FTSW_Admin {

	/**
	 * Singleton.
	 *
	 * @var FTSW_Admin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return FTSW_Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_action( 'admin_post_ftsw_test_delivery', array( $this, 'handle_test_delivery' ) );
		add_action( 'admin_post_ftsw_generate_secret', array( $this, 'handle_generate_secret' ) );
		add_action( 'admin_post_ftsw_retry', array( $this, 'handle_retry' ) );
		add_action( 'admin_post_ftsw_delete_log', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_ftsw_bulk_logs', array( $this, 'handle_bulk' ) );
		add_action( 'admin_init', array( $this, 'maybe_schedule' ) );
	}

	/**
	 * Make sure cron events exist even if activation was skipped (e.g. copied files).
	 */
	public function maybe_schedule() {
		if ( current_user_can( 'manage_options' ) ) {
			FTSW_Queue::schedule();
		}
	}

	/**
	 * Add Settings subpages.
	 */
	public function menu() {
		add_options_page(
			__( 'Forms to Sheets', 'forms-to-sheets-webhook' ),
			__( 'Forms to Sheets', 'forms-to-sheets-webhook' ),
			'manage_options',
			'forms-to-sheets-webhook',
			array( $this, 'render_settings' )
		);

		add_submenu_page(
			'options-general.php',
			__( 'Forms to Sheets Log', 'forms-to-sheets-webhook' ),
			__( 'Forms to Sheets Log', 'forms-to-sheets-webhook' ),
			'manage_options',
			'forms-to-sheets-webhook-log',
			array( $this, 'render_log' )
		);
	}

	/**
	 * Enqueue assets only on our screens.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ) {
		$pages = array(
			'settings_page_forms-to-sheets-webhook',
			'settings_page_forms-to-sheets-webhook-log',
		);
		if ( ! in_array( $hook, $pages, true ) ) {
			return;
		}

		wp_enqueue_style(
			'ftsw-admin',
			FTSW_URL . 'assets/css/admin.css',
			array(),
			FTSW_VERSION
		);
		wp_enqueue_script(
			'ftsw-admin',
			FTSW_URL . 'assets/js/admin.js',
			array(),
			FTSW_VERSION,
			true
		);
	}

	/**
	 * Prompt the admin to finish setup.
	 */
	public function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( FTSW_Settings::is_configured() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && isset( $screen->id ) && 'settings_page_forms-to-sheets-webhook' === $screen->id ) {
			return;
		}

		$url = admin_url( 'options-general.php?page=forms-to-sheets-webhook' );
		echo '<div class="notice notice-warning"><p>';
		echo wp_kses(
			sprintf(
				/* translators: %s: settings URL. */
				__( 'TidyRox Forms to Sheets is installed but not configured. <a href="%s">Add a webhook URL and shared secret</a> to start delivering submissions.', 'forms-to-sheets-webhook' ),
				esc_url( $url )
			),
			array( 'a' => array( 'href' => array() ) )
		);
		echo '</p></div>';
	}

	/**
	 * Settings page.
	 */
	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'forms-to-sheets-webhook' ) );
		}

		$settings = FTSW_Settings::get_all();
		$catalog  = FTSW_Integrations::catalog();
		$maps     = wp_json_encode( $settings['field_maps'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$secret   = $settings['shared_secret'] ? FTSW_Settings::secret_placeholder() : '';

		if ( isset( $_GET['ftsw_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->flash_notice( sanitize_key( wp_unslash( $_GET['ftsw_notice'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		settings_errors( FTSW_OPTION_KEY );
		?>
		<div class="wrap ftsw-wrap">
			<h1><?php echo esc_html__( 'TidyRox Forms to Sheets', 'forms-to-sheets-webhook' ); ?></h1>
			<p class="ftsw-lead">
				<?php echo esc_html__( 'Send form submissions to a webhook — typically a Google Apps Script web app that appends a row to a Google Sheet. Retries, deduplication, and a delivery log are built in.', 'forms-to-sheets-webhook' ); ?>
			</p>

			<form method="post" action="options.php" class="ftsw-settings-form">
				<?php settings_fields( 'ftsw_settings_group' ); ?>

				<h2 class="title"><?php echo esc_html__( 'Connection', 'forms-to-sheets-webhook' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ftsw-webhook-url"><?php echo esc_html__( 'Webhook URL', 'forms-to-sheets-webhook' ); ?></label></th>
						<td>
							<input type="url" class="regular-text code" id="ftsw-webhook-url" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[webhook_url]" value="<?php echo esc_attr( $settings['webhook_url'] ); ?>" placeholder="https://script.google.com/macros/s/…/exec" />
							<p class="description"><?php echo esc_html__( 'Use HTTPS (http://localhost and http://127.0.0.1 are allowed for local testing). For Google Apps Script, use the Web App deployment URL.', 'forms-to-sheets-webhook' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ftsw-shared-secret"><?php echo esc_html__( 'Shared secret', 'forms-to-sheets-webhook' ); ?></label></th>
						<td>
							<input type="password" class="regular-text code" id="ftsw-shared-secret" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[shared_secret]" value="<?php echo esc_attr( $secret ); ?>" autocomplete="new-password" />
							<p class="description"><?php echo esc_html__( 'Used to compute an HMAC-SHA256 signature (X-FTSW-Signature). Leave the placeholder unchanged to keep the current secret. Store the same value in the Apps Script property SHARED_SECRET.', 'forms-to-sheets-webhook' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php echo esc_html__( 'Form sources', 'forms-to-sheets-webhook' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Listen to', 'forms-to-sheets-webhook' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $catalog as $slug => $meta ) : ?>
									<?php
									$detected = call_user_func( $meta['detect'] );
									$checked  = in_array( $slug, (array) $settings['enabled_sources'], true );
									?>
									<label class="ftsw-source">
										<input type="checkbox" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[enabled_sources][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $checked ); ?> />
										<?php echo esc_html( $meta['label'] ); ?>
										<span class="ftsw-pill <?php echo $detected ? 'is-on' : 'is-off'; ?>">
											<?php echo $detected ? esc_html__( 'detected', 'forms-to-sheets-webhook' ) : esc_html__( 'not installed', 'forms-to-sheets-webhook' ); ?>
										</span>
									</label>
									<br />
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php echo esc_html__( 'Sources are hooked only when the corresponding plugin is active. Hook names: wpcf7_submit, wpforms_process_complete, fluentform/submission_inserted, gform_after_submission.', 'forms-to-sheets-webhook' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ftsw-field-maps"><?php echo esc_html__( 'Field mapping (JSON)', 'forms-to-sheets-webhook' ); ?></label></th>
						<td>
							<textarea id="ftsw-field-maps" class="large-text code" rows="8" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[field_maps_json]"><?php echo esc_textarea( $maps ? $maps : "[]" ); ?></textarea>
							<p class="description">
								<?php echo esc_html__( 'Leave as [] to pass every field through unchanged. To rename fields for a specific form, use:', 'forms-to-sheets-webhook' ); ?>
								<code>[{"source":"contact-form-7","form_id":"5","map":{"your-name":"Name","your-email":"Email"}}]</code>
							</p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php echo esc_html__( 'Delivery', 'forms-to-sheets-webhook' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ftsw-timeout"><?php echo esc_html__( 'HTTP timeout (seconds)', 'forms-to-sheets-webhook' ); ?></label></th>
						<td><input type="number" min="3" max="60" id="ftsw-timeout" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[timeout]" value="<?php echo esc_attr( (string) $settings['timeout'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="ftsw-max-attempts"><?php echo esc_html__( 'Max attempts', 'forms-to-sheets-webhook' ); ?></label></th>
						<td>
							<input type="number" min="1" max="20" id="ftsw-max-attempts" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[max_attempts]" value="<?php echo esc_attr( (string) $settings['max_attempts'] ); ?>" />
							<p class="description"><?php echo esc_html__( 'Failed deliveries are retried by WP-Cron with exponential backoff (5 minutes, then 15, 45, … up to 24 hours).', 'forms-to-sheets-webhook' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Retry queue', 'forms-to-sheets-webhook' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[retry_enabled]" value="1" <?php checked( (int) $settings['retry_enabled'], 1 ); ?> />
								<?php echo esc_html__( 'Enable WP-Cron retries', 'forms-to-sheets-webhook' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ftsw-retention"><?php echo esc_html__( 'Log retention (days)', 'forms-to-sheets-webhook' ); ?></label></th>
						<td>
							<input type="number" min="0" max="365" id="ftsw-retention" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[retention_days]" value="<?php echo esc_attr( (string) $settings['retention_days'] ); ?>" />
							<p class="description"><?php echo esc_html__( '0 keeps logs forever. Older rows are deleted daily.', 'forms-to-sheets-webhook' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Store payloads', 'forms-to-sheets-webhook' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( FTSW_OPTION_KEY ); ?>[store_payloads]" value="1" <?php checked( (int) $settings['store_payloads'], 1 ); ?> />
								<?php echo esc_html__( 'Keep a copy of each JSON payload in the log (required for retries). Payloads may contain personal data; only administrators can view them.', 'forms-to-sheets-webhook' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'forms-to-sheets-webhook' ) ); ?>
			</form>

			<hr />

			<h2><?php echo esc_html__( 'Generate a shared secret', 'forms-to-sheets-webhook' ); ?></h2>
			<p><?php echo esc_html__( 'Creates a new random secret, saves it, and shows it once. Update the Apps Script property SHARED_SECRET to match.', 'forms-to-sheets-webhook' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Replace the current shared secret? Existing webhook deployments must be updated.');">
				<input type="hidden" name="action" value="ftsw_generate_secret" />
				<?php wp_nonce_field( 'ftsw_generate_secret' ); ?>
				<?php submit_button( __( 'Generate secret', 'forms-to-sheets-webhook' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php echo esc_html__( 'Test delivery', 'forms-to-sheets-webhook' ); ?></h2>
			<p><?php echo esc_html__( 'Sends a sample payload to the saved webhook URL, signed with the saved secret. Save settings first if you just changed them.', 'forms-to-sheets-webhook' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ftsw_test_delivery" />
				<?php wp_nonce_field( 'ftsw_test_delivery' ); ?>
				<?php submit_button( __( 'Send test payload', 'forms-to-sheets-webhook' ), 'secondary', 'submit', false ); ?>
			</form>

			<p>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=forms-to-sheets-webhook-log' ) ); ?>">
					<?php echo esc_html__( 'View delivery log', 'forms-to-sheets-webhook' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Log page.
	 */
	public function render_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'forms-to-sheets-webhook' ) );
		}

		if ( isset( $_GET['ftsw_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->flash_notice( sanitize_key( wp_unslash( $_GET['ftsw_notice'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$view_id = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $view_id ) {
			$this->render_log_detail( $view_id );
			return;
		}

		$table = new FTSW_Logs_List_Table();
		$table->prepare_items();
		?>
		<div class="wrap ftsw-wrap">
			<h1><?php echo esc_html__( 'Forms to Sheets — delivery log', 'forms-to-sheets-webhook' ); ?></h1>
			<form method="get">
				<input type="hidden" name="page" value="forms-to-sheets-webhook-log" />
				<?php
				$table->views();
				$table->search_box( __( 'Search logs', 'forms-to-sheets-webhook' ), 'ftsw-logs' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Single-row payload viewer.
	 *
	 * @param int $id Row ID.
	 */
	private function render_log_detail( $id ) {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! wp_verify_nonce( $nonce, 'ftsw_view_' . $id ) ) {
			wp_die( esc_html__( 'The link has expired. Go back to the log and try again.', 'forms-to-sheets-webhook' ) );
		}

		$row = FTSW_Logger::get( $id );
		if ( ! $row ) {
			wp_die( esc_html__( 'Log entry not found.', 'forms-to-sheets-webhook' ) );
		}

		$payload = $row['payload'] ? $row['payload'] : '{}';
		$pretty  = $payload;
		$decoded = json_decode( $payload, true );
		if ( is_array( $decoded ) ) {
			$pretty = wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		$back = admin_url( 'options-general.php?page=forms-to-sheets-webhook-log' );
		?>
		<div class="wrap ftsw-wrap">
			<h1><?php echo esc_html__( 'Log entry', 'forms-to-sheets-webhook' ); ?> #<?php echo esc_html( (string) $row['id'] ); ?></h1>
			<p><a href="<?php echo esc_url( $back ); ?>">&larr; <?php echo esc_html__( 'Back to log', 'forms-to-sheets-webhook' ); ?></a></p>
			<table class="widefat striped">
				<tbody>
					<tr><th><?php echo esc_html__( 'Status', 'forms-to-sheets-webhook' ); ?></th><td><?php echo esc_html( $row['status'] ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Source', 'forms-to-sheets-webhook' ); ?></th><td><?php echo esc_html( $row['source'] ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Form', 'forms-to-sheets-webhook' ); ?></th><td><?php echo esc_html( $row['form_title'] . ' (' . $row['form_id'] . ')' ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Hash', 'forms-to-sheets-webhook' ); ?></th><td><code><?php echo esc_html( $row['submission_hash'] ); ?></code></td></tr>
					<tr><th><?php echo esc_html__( 'Attempts', 'forms-to-sheets-webhook' ); ?></th><td><?php echo esc_html( (string) $row['attempts'] . ' / ' . $row['max_attempts'] ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'HTTP', 'forms-to-sheets-webhook' ); ?></th><td><?php echo esc_html( (string) $row['http_code'] ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Error', 'forms-to-sheets-webhook' ); ?></th><td><?php echo esc_html( (string) $row['last_error'] ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Created (UTC)', 'forms-to-sheets-webhook' ); ?></th><td><?php echo esc_html( $row['created_at'] ); ?></td></tr>
				</tbody>
			</table>
			<h2><?php echo esc_html__( 'Payload', 'forms-to-sheets-webhook' ); ?></h2>
			<pre class="ftsw-payload"><?php echo esc_html( $pretty ); ?></pre>
			<?php if ( $row['response_body'] ) : ?>
				<h2><?php echo esc_html__( 'Last response', 'forms-to-sheets-webhook' ); ?></h2>
				<pre class="ftsw-payload"><?php echo esc_html( $row['response_body'] ); ?></pre>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Print a one-time admin notice from a query flag.
	 *
	 * @param string $code Notice code.
	 */
	private function flash_notice( $code ) {
		$map = array(
			'test_ok'      => array( 'success', __( 'Test payload was delivered successfully.', 'forms-to-sheets-webhook' ) ),
			'test_fail'    => array( 'error', __( 'Test payload could not be delivered. Check the delivery log for details.', 'forms-to-sheets-webhook' ) ),
			'not_ready'    => array( 'error', __( 'Save a webhook URL and shared secret first.', 'forms-to-sheets-webhook' ) ),
			'retried'      => array( 'success', __( 'The selected entries were queued for retry.', 'forms-to-sheets-webhook' ) ),
			'deleted'      => array( 'success', __( 'The selected entries were deleted.', 'forms-to-sheets-webhook' ) ),
			'secret_ok'    => array( 'success', __( 'A new shared secret was generated. Copy it into your Apps Script properties before you close this page — it is stored but not shown in full.', 'forms-to-sheets-webhook' ) ),
		);
		if ( ! isset( $map[ $code ] ) ) {
			return;
		}
		echo '<div class="notice notice-' . esc_attr( $map[ $code ][0] ) . ' is-dismissible"><p>' . esc_html( $map[ $code ][1] ) . '</p></div>';
		if ( 'secret_ok' === $code ) {
			$shown = get_transient( 'ftsw_new_secret_' . get_current_user_id() );
			if ( $shown ) {
				delete_transient( 'ftsw_new_secret_' . get_current_user_id() );
				echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'New secret (shown once):', 'forms-to-sheets-webhook' ) . '</strong> <code>' . esc_html( $shown ) . '</code></p></div>';
			}
		}
	}

	/**
	 * Capability + nonce helper. Dies on failure.
	 *
	 * @param string $action Nonce action.
	 */
	private function require_admin_post( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'forms-to-sheets-webhook' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Send a test payload.
	 */
	public function handle_test_delivery() {
		$this->require_admin_post( 'ftsw_test_delivery' );

		$redirect = admin_url( 'options-general.php?page=forms-to-sheets-webhook' );
		if ( ! FTSW_Settings::is_configured() ) {
			wp_safe_redirect( add_query_arg( 'ftsw_notice', 'not_ready', $redirect ) );
			exit;
		}

		$fields = array(
			'Name'    => 'Demo Visitor',
			'Email'   => 'demo@example.com',
			'Message' => 'This is a test payload from TidyRox Forms to Sheets.',
		);

		// Unique each click so tests are not treated as duplicates.
		$result = FTSW_Dispatcher::ingest(
			'test',
			'demo',
			'Test delivery',
			$fields,
			'test-' . wp_generate_password( 12, false, false )
		);

		$code = ( ! empty( $result['ok'] ) && empty( $result['duplicate'] ) ) ? 'test_ok' : 'test_fail';
		if ( ! empty( $result['ok'] ) ) {
			$code = 'test_ok';
		}
		wp_safe_redirect( add_query_arg( 'ftsw_notice', $code, $redirect ) );
		exit;
	}

	/**
	 * Generate and persist a new secret. Shown once via query arg.
	 */
	public function handle_generate_secret() {
		$this->require_admin_post( 'ftsw_generate_secret' );
		$settings = FTSW_Settings::get_all();
		$secret   = wp_generate_password( 32, true, true );
		$settings['shared_secret'] = $secret;
		update_option( FTSW_OPTION_KEY, $settings );
		set_transient( 'ftsw_new_secret_' . get_current_user_id(), $secret, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect(
			add_query_arg(
				'ftsw_notice',
				'secret_ok',
				admin_url( 'options-general.php?page=forms-to-sheets-webhook' )
			)
		);
		exit;
	}

	/**
	 * Retry a single log row.
	 */
	public function handle_retry() {
		$this->require_admin_post( 'ftsw_retry' );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		if ( $id ) {
			$row = FTSW_Logger::get( $id );
			if ( $row ) {
				FTSW_Logger::reset_for_retry( $id );
				$row = FTSW_Logger::get( $id );
				FTSW_Dispatcher::send_row( $row );
			}
		}
		wp_safe_redirect( add_query_arg( 'ftsw_notice', 'retried', admin_url( 'options-general.php?page=forms-to-sheets-webhook-log' ) ) );
		exit;
	}

	/**
	 * Delete a single log row.
	 */
	public function handle_delete() {
		$this->require_admin_post( 'ftsw_delete_log' );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		if ( $id ) {
			FTSW_Logger::delete_ids( array( $id ) );
		}
		wp_safe_redirect( add_query_arg( 'ftsw_notice', 'deleted', admin_url( 'options-general.php?page=forms-to-sheets-webhook-log' ) ) );
		exit;
	}

	/**
	 * Bulk retry / delete.
	 */
	public function handle_bulk() {
		$this->require_admin_post( 'ftsw_bulk_logs' );
		$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$do     = isset( $_POST['ftsw_bulk'] ) ? sanitize_key( wp_unslash( $_POST['ftsw_bulk'] ) ) : '';
		$notice = 'retried';

		if ( 'delete' === $do ) {
			FTSW_Logger::delete_ids( $ids );
			$notice = 'deleted';
		} elseif ( 'retry' === $do ) {
			foreach ( $ids as $id ) {
				if ( FTSW_Logger::reset_for_retry( $id ) ) {
					$row = FTSW_Logger::get( $id );
					if ( $row ) {
						FTSW_Dispatcher::send_row( $row );
					}
				}
			}
		}

		wp_safe_redirect( add_query_arg( 'ftsw_notice', $notice, admin_url( 'options-general.php?page=forms-to-sheets-webhook-log' ) ) );
		exit;
	}
}
