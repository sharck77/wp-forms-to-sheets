<?php
/**
 * WP_List_Table for the delivery log.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class FTSW_Logs_List_Table
 */
class FTSW_Logs_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'ftsw_log',
				'plural'   => 'ftsw_logs',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'created_at' => __( 'When (UTC)', 'forms-to-sheets-webhook' ),
			'source'     => __( 'Source', 'forms-to-sheets-webhook' ),
			'form'       => __( 'Form', 'forms-to-sheets-webhook' ),
			'status'     => __( 'Status', 'forms-to-sheets-webhook' ),
			'attempts'   => __( 'Attempts', 'forms-to-sheets-webhook' ),
			'http_code'  => __( 'HTTP', 'forms-to-sheets-webhook' ),
			'last_error' => __( 'Last error', 'forms-to-sheets-webhook' ),
		);
	}

	/**
	 * Sortable columns (display only; we always sort by id DESC).
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Status views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base    = admin_url( 'options-general.php?page=forms-to-sheets-webhook-log' );
		$stats   = FTSW_Logger::stats( 0 );
		$views   = array();

		$all_label = sprintf(
			/* translators: %d: total rows. */
			__( 'All <span class="count">(%d)</span>', 'forms-to-sheets-webhook' ),
			(int) $stats['total']
		);
		$views['all'] = '<a href="' . esc_url( $base ) . '" class="' . ( '' === $current ? 'current' : '' ) . '">' . $all_label . '</a>';

		foreach ( array( 'success', 'pending', 'failed', 'skipped_duplicate' ) as $status ) {
			$label          = $status;
			$count          = isset( $stats[ $status ] ) ? (int) $stats[ $status ] : 0;
			$url            = add_query_arg( 'status', $status, $base );
			$class          = $current === $status ? 'current' : '';
			$views[ $status ] = '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . ' <span class="count">(' . $count . ')</span></a>';
		}

		return $views;
	}

	/**
	 * Primary column includes row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	public function column_created_at( $item ) {
		$view = wp_nonce_url(
			add_query_arg(
				array(
					'page' => 'forms-to-sheets-webhook-log',
					'view' => $item['id'],
				),
				admin_url( 'options-general.php' )
			),
			'ftsw_view_' . $item['id']
		);
		$retry = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'ftsw_retry',
					'id'     => $item['id'],
				),
				admin_url( 'admin-post.php' )
			),
			'ftsw_retry'
		);
		$delete = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'ftsw_delete_log',
					'id'     => $item['id'],
				),
				admin_url( 'admin-post.php' )
			),
			'ftsw_delete_log'
		);

		$actions = array(
			'view'  => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View payload', 'forms-to-sheets-webhook' ) . '</a>',
			'retry' => '<a href="' . esc_url( $retry ) . '">' . esc_html__( 'Retry', 'forms-to-sheets-webhook' ) . '</a>',
			'delete' => '<a href="' . esc_url( $delete ) . '" class="submitdelete">' . esc_html__( 'Delete', 'forms-to-sheets-webhook' ) . '</a>',
		);

		return '<strong>' . esc_html( $item['created_at'] ) . '</strong>' . $this->row_actions( $actions );
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( $item['id'] ) . '" />';
	}

	/**
	 * Form column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	public function column_form( $item ) {
		$title = $item['form_title'] ? $item['form_title'] : '—';
		$id    = $item['form_id'] ? $item['form_id'] : '—';
		return esc_html( $title ) . '<br><code>' . esc_html( $id ) . '</code>';
	}

	/**
	 * Status badge.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	public function column_status( $item ) {
		return '<span class="ftsw-status ftsw-status--' . esc_attr( $item['status'] ) . '">' . esc_html( $item['status'] ) . '</span>';
	}

	/**
	 * Default column renderer.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		if ( 'attempts' === $column_name ) {
			return esc_html( (string) $item['attempts'] . ' / ' . $item['max_attempts'] );
		}
		if ( 'last_error' === $column_name ) {
			$err = $item['last_error'] ? $item['last_error'] : '';
			if ( strlen( $err ) > 80 ) {
				$err = substr( $err, 0, 80 ) . '…';
			}
			return esc_html( $err );
		}
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '';
	}

	/**
	 * Bulk actions. Applied via a custom admin-post handler because
	 * options.php query forms cannot post to admin-post easily together
	 * with WP_List_Table. We hook process_bulk_action on load.
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		return array();
	}

	/**
	 * Extra table nav: bulk form posts to admin-post.php.
	 *
	 * @param string $which Top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		?>
		<div class="alignleft actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ftsw-bulk-form" onsubmit="return ftswCopyChecked(this);">
				<input type="hidden" name="action" value="ftsw_bulk_logs" />
				<?php wp_nonce_field( 'ftsw_bulk_logs' ); ?>
				<select name="ftsw_bulk">
					<option value="retry"><?php echo esc_html__( 'Retry selected', 'forms-to-sheets-webhook' ); ?></option>
					<option value="delete"><?php echo esc_html__( 'Delete selected', 'forms-to-sheets-webhook' ); ?></option>
				</select>
				<?php submit_button( __( 'Apply', 'forms-to-sheets-webhook' ), 'action', 'ftsw-do-bulk', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Query and prepare items.
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

		$per_page = 20;
		$paged    = $this->get_pagenum();
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$result = FTSW_Logger::query(
			array(
				'per_page' => $per_page,
				'paged'    => $paged,
				'status'   => $status,
				's'        => $search,
			)
		);

		$this->items = $result['rows'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No deliveries logged yet. Send a test payload or submit a form.', 'forms-to-sheets-webhook' );
	}
}
