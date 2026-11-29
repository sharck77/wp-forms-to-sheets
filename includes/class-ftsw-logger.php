<?php
/**
 * Delivery log table and queries.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Logger
 */
class FTSW_Logger {

	/**
	 * Table suffix (without the $wpdb prefix).
	 */
	const TABLE = 'ftsw_logs';

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Create or update the log table.
	 */
	public static function create_table() {
		global $wpdb;

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			source varchar(64) NOT NULL DEFAULT '',
			form_id varchar(64) NOT NULL DEFAULT '',
			form_title varchar(255) NOT NULL DEFAULT '',
			submission_hash char(64) NOT NULL,
			payload longtext NULL,
			status varchar(32) NOT NULL DEFAULT 'pending',
			attempts smallint unsigned NOT NULL DEFAULT 0,
			max_attempts smallint unsigned NOT NULL DEFAULT 5,
			next_retry_at datetime DEFAULT NULL,
			http_code smallint unsigned DEFAULT NULL,
			last_error text NULL,
			response_body text NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY submission_hash (submission_hash),
			KEY status_retry (status, next_retry_at),
			KEY created_at (created_at)
		) {$collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Upgrade the table when the stored schema version is stale.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( 'ftsw_db_version', '' );
		if ( FTSW_DB_VERSION !== $installed ) {
			self::create_table();
			update_option( 'ftsw_db_version', FTSW_DB_VERSION );
		}
	}

	/**
	 * Insert a new log row. Returns existing ID if the hash already exists.
	 *
	 * @param array $data Row data.
	 * @return array { id, duplicate }
	 */
	public static function insert( array $data ) {
		global $wpdb;

		$hash = isset( $data['submission_hash'] ) ? $data['submission_hash'] : '';
		if ( $hash ) {
			$existing = self::get_by_hash( $hash );
			if ( $existing ) {
				return array(
					'id'        => (int) $existing['id'],
					'duplicate' => true,
					'row'       => $existing,
				);
			}
		}

		$now = current_time( 'mysql', true );

		$row = array(
			'created_at'       => $now,
			'updated_at'       => $now,
			'source'           => isset( $data['source'] ) ? substr( (string) $data['source'], 0, 64 ) : '',
			'form_id'          => isset( $data['form_id'] ) ? substr( (string) $data['form_id'], 0, 64 ) : '',
			'form_title'       => isset( $data['form_title'] ) ? substr( (string) $data['form_title'], 0, 255 ) : '',
			'submission_hash'  => $hash,
			'payload'          => isset( $data['payload'] ) ? $data['payload'] : null,
			'status'           => isset( $data['status'] ) ? $data['status'] : 'pending',
			'attempts'         => isset( $data['attempts'] ) ? (int) $data['attempts'] : 0,
			'max_attempts'     => isset( $data['max_attempts'] ) ? (int) $data['max_attempts'] : (int) FTSW_Settings::get( 'max_attempts', 5 ),
			'next_retry_at'    => isset( $data['next_retry_at'] ) ? $data['next_retry_at'] : $now,
			'http_code'        => isset( $data['http_code'] ) ? $data['http_code'] : null,
			'last_error'       => isset( $data['last_error'] ) ? $data['last_error'] : null,
			'response_body'    => isset( $data['response_body'] ) ? $data['response_body'] : null,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert( self::table(), $row );
		if ( ! $ok ) {
			// Unique race: another request inserted the same hash.
			$existing = self::get_by_hash( $hash );
			if ( $existing ) {
				return array(
					'id'        => (int) $existing['id'],
					'duplicate' => true,
					'row'       => $existing,
				);
			}
			return array(
				'id'        => 0,
				'duplicate' => false,
				'row'       => null,
				'error'     => $wpdb->last_error,
			);
		}

		return array(
			'id'        => (int) $wpdb->insert_id,
			'duplicate' => false,
			'row'       => array_merge( $row, array( 'id' => (int) $wpdb->insert_id ) ),
		);
	}

	/**
	 * Update a log row by ID.
	 *
	 * @param int   $id   Row ID.
	 * @param array $data Fields to update.
	 * @return bool
	 */
	public static function update( $id, array $data ) {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->update( self::table(), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Get one row by ID.
	 *
	 * @param int $id Row ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Get one row by submission hash.
	 *
	 * @param string $hash Hash.
	 * @return array|null
	 */
	public static function get_by_hash( $hash ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE submission_hash = %s", $hash ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Rows ready to retry.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function due( $limit = 20 ) {
		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );
		$limit = absint( $limit );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status IN ('pending','failed') AND attempts < max_attempts AND (next_retry_at IS NULL OR next_retry_at <= %s) ORDER BY next_retry_at ASC, id ASC LIMIT %d",
				$now,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Paginated list for the admin table.
	 *
	 * @param array $args Query args.
	 * @return array { rows, total }
	 */
	public static function query( array $args ) {
		global $wpdb;
		$table    = self::table();
		$per_page = isset( $args['per_page'] ) ? max( 1, absint( $args['per_page'] ) ) : 20;
		$page     = isset( $args['paged'] ) ? max( 1, absint( $args['paged'] ) ) : 1;
		$offset   = ( $page - 1 ) * $per_page;
		$status   = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : '';
		$search   = isset( $args['s'] ) ? trim( (string) $args['s'] ) : '';

		$where = 'WHERE 1=1';
		$params = array();
		if ( $status ) {
			$where   .= ' AND status = %s';
			$params[] = $status;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where   .= ' AND (form_title LIKE %s OR form_id LIKE %s OR source LIKE %s OR submission_hash LIKE %s OR last_error LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$count_sql = "SELECT COUNT(*) FROM {$table} {$where}";
		$list_sql  = "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT %d OFFSET %d";

		if ( $params ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
			$params_list = array_merge( $params, array( $per_page, $offset ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $params_list ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
		}

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Aggregate counts for the status widget.
	 *
	 * @param int $days Number of days (0 = all time).
	 * @return array
	 */
	public static function stats( $days = 7 ) {
		global $wpdb;
		$table = self::table();
		$days  = absint( $days );

		$where = '';
		if ( $days > 0 ) {
			$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
			$where = $wpdb->prepare( 'WHERE created_at >= %s', $since );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} {$where} GROUP BY status", ARRAY_A );
		$out    = array(
			'success'           => 0,
			'pending'           => 0,
			'failed'            => 0,
			'skipped_duplicate' => 0,
			'total'             => 0,
		);
		if ( $counts ) {
			foreach ( $counts as $row ) {
				$status = $row['status'];
				$n      = (int) $row['n'];
				if ( isset( $out[ $status ] ) ) {
					$out[ $status ] = $n;
				}
				$out['total'] += $n;
			}
		}

		$success_where = $where ? $where . " AND status = 'success'" : "WHERE status = 'success'";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['last_success_at'] = $wpdb->get_var( "SELECT created_at FROM {$table} {$success_where} ORDER BY id DESC LIMIT 1" );

		return $out;
	}

	/**
	 * Delete one or many rows.
	 *
	 * @param array $ids IDs.
	 * @return int Deleted count.
	 */
	public static function delete_ids( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$table  = self::table();
		$in     = implode( ',', $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query( "DELETE FROM {$table} WHERE id IN ({$in})" );
		return (int) $deleted;
	}

	/**
	 * Drop rows older than the retention window. 0 days means "keep forever".
	 *
	 * @return int
	 */
	public static function purge_expired() {
		global $wpdb;
		$days = (int) FTSW_Settings::get( 'retention_days', 30 );
		if ( $days <= 0 ) {
			return 0;
		}
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Re-queue a row for an immediate retry.
	 *
	 * @param int $id Row ID.
	 * @return bool
	 */
	public static function reset_for_retry( $id ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		return self::update(
			$id,
			array(
				'status'        => 'pending',
				'next_retry_at' => current_time( 'mysql', true ),
				'last_error'    => $row['last_error'],
			)
		);
	}
}
