<?php
/**
 * The four tables of the plugin.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.

/**
 * Schema and every query that writes.
 */
class Store {

	const SCHEMA = '2';

	const TABLES = array( 'report', 'missing', 'redirect', 'link' );

	/**
	 * Full table name.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'megv_bl_' . $name;
	}

	/**
	 * Create or update the tables.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( get_option( 'megv_bl_schema' ) === self::SCHEMA ) {
			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		dbDelta(
			'CREATE TABLE ' . self::table( 'report' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(20) NOT NULL,
			status varchar(16) NOT NULL,
			message text NOT NULL,
			note text NOT NULL,
			page_path varchar(1000) NOT NULL DEFAULT '',
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(100) NOT NULL DEFAULT '',
			visitor varchar(64) NOT NULL DEFAULT '',
			content_hash char(32) NOT NULL DEFAULT '',
			repeats int(10) unsigned NOT NULL DEFAULT 0,
			consent_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_created (status,created_at),
			KEY visitor_created (visitor,created_at),
			KEY email (email),
			KEY user_id (user_id),
			KEY order_id (order_id),
			KEY content_hash (content_hash),
			KEY created_at (created_at)
			) $charset;"
		);

		dbDelta(
			'CREATE TABLE ' . self::table( 'missing' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			path_hash char(32) NOT NULL,
			path varchar(1600) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			bot_hits int(10) unsigned NOT NULL DEFAULT 0,
			internal_hits int(10) unsigned NOT NULL DEFAULT 0,
			referrer varchar(500) NOT NULL DEFAULT '',
			status varchar(12) NOT NULL DEFAULT 'new',
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY path_hash (path_hash),
			KEY status_hits (status,hits,last_seen),
			KEY hits (hits),
			KEY last_seen (last_seen)
			) $charset;"
		);

		dbDelta(
			'CREATE TABLE ' . self::table( 'redirect' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_hash char(32) NOT NULL,
			source varchar(1600) NOT NULL,
			target varchar(1000) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			last_hit datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_hash (source_hash)
			) $charset;"
		);

		dbDelta(
			'CREATE TABLE ' . self::table( 'link' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(32) NOT NULL,
			url varchar(2000) NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			place varchar(12) NOT NULL,
			state varchar(12) NOT NULL DEFAULT 'pending',
			code smallint(5) unsigned NOT NULL DEFAULT 0,
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY place (url_hash,product_id,place),
			KEY state (state)
			) $charset;"
		);

		update_option( 'megv_bl_schema', self::SCHEMA );
	}

	/**
	 * Current time, UTC.
	 *
	 * @param int $ago Seconds before now.
	 * @return string
	 */
	public static function now( $ago = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() - $ago );
	}

	/**
	 * Count rows, optionally by one column.
	 *
	 * @param string $table Short name.
	 * @param string $where Column or ''.
	 * @param string $value Value.
	 * @return int
	 */
	public static function count( $table, $where = '', $value = '' ) {
		global $wpdb;

		if ( '' === $where ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table( $table ) ) );
		}

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %s', self::table( $table ), $where, $value ) );
	}

	/**
	 * One row.
	 *
	 * @param string $table Short name.
	 * @param int    $id    Id.
	 * @return object|null
	 */
	public static function row( $table, $id ) {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( $table ), $id ) );
	}

	/**
	 * One page of rows, newest or most visited first.
	 *
	 * @param string $table  Short name.
	 * @param string $status Status to show, or ''.
	 * @param string $order  Column, descending.
	 * @param int    $page   Page from 1.
	 * @param int    $per    Rows.
	 * @return object[]
	 */
	public static function page( $table, $status, $order, $page, $per ) {
		global $wpdb;

		$offset = max( 0, $page - 1 ) * $per;

		if ( '' === $status ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d', self::table( $table ), $order, $per, $offset ) );
		}

		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d', self::table( $table ), $status, $order, $per, $offset ) );
	}

	/**
	 * Change one row.
	 *
	 * @param string $table Short name.
	 * @param int    $id    Id.
	 * @param array  $data  Values.
	 * @return void
	 */
	public static function update( $table, $id, array $data ) {
		global $wpdb;

		$wpdb->update( self::table( $table ), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Delete one row.
	 *
	 * @param string $table Short name.
	 * @param int    $id    Id.
	 * @return void
	 */
	public static function delete( $table, $id ) {
		global $wpdb;

		$wpdb->delete( self::table( $table ), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Add a report.
	 *
	 * @param array $data Values.
	 * @return int Id, 0 on failure.
	 */
	public static function add_report( array $data ) {
		global $wpdb;

		return $wpdb->insert( self::table( 'report' ), $data ) ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Make room for one more report.
	 *
	 * @param int $max Most reports kept.
	 * @return bool False when the table is full of unfinished reports.
	 */
	public static function room_for_report( $max ) {
		global $wpdb;

		$over = self::count( 'report' ) - $max + 1;

		if ( $over <= 0 ) {
			return true;
		}

		$removed = (int) $wpdb->query(
			$wpdb->prepare( "DELETE FROM %i WHERE status IN ('spam','duplicate','resolved') ORDER BY created_at ASC, id ASC LIMIT %d", self::table( 'report' ), $over )
		);

		return $removed >= $over;
	}

	/**
	 * Count a visit of an address that was not found, keeping the table inside its limit.
	 *
	 * @param string $path     Masked path and query.
	 * @param bool   $bot      Robot visit.
	 * @param bool   $internal Followed a link of this site.
	 * @param string $referrer Masked referring page.
	 * @param int    $max      Most addresses kept.
	 * @return void
	 */
	public static function count_missing( $path, $bot, $internal, $referrer, $max ) {
		global $wpdb;

		$table  = self::table( 'missing' );
		$now    = self::now();
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (path_hash, path, hits, bot_hits, internal_hits, referrer, first_seen, last_seen)
				VALUES (%s, %s, %d, %d, %d, %s, %s, %s)
				ON DUPLICATE KEY UPDATE hits = hits + VALUES(hits), bot_hits = bot_hits + VALUES(bot_hits),
				internal_hits = internal_hits + VALUES(internal_hits), last_seen = VALUES(last_seen),
				referrer = IF(VALUES(referrer) = \'\', referrer, VALUES(referrer)),
				status = IF(status IN (\'fixed\',\'redirected\'), \'new\', status)',
				$table,
				md5( Rules::lower( $path ) ),
				$path,
				$bot ? 0 : 1,
				$bot ? 1 : 0,
				$internal ? 1 : 0,
				$referrer,
				$now,
				$now
			)
		);

		// 1 means a new row; an existing row reports 2.
		if ( 1 !== (int) $result ) {
			return;
		}

		$over = self::count( 'missing' ) - $max;

		if ( $over <= 0 ) {
			return;
		}

		// Remove a slice at once, so a flood of random addresses does not delete on every visit.
		$batch = $over + max( 1, (int) floor( $max / 50 ) ) - 1;
		$newid = (int) $wpdb->insert_id;

		$removed = (int) $wpdb->query(
			$wpdb->prepare( "DELETE FROM %i WHERE status = 'new' AND id <> %d ORDER BY hits ASC, last_seen ASC, id ASC LIMIT %d", $table, $newid, $batch )
		);

		if ( $removed < $over ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <> %d ORDER BY last_seen ASC, id ASC LIMIT %d', $table, $newid, $over - $removed ) );
		}
	}

	/**
	 * The redirect of an address.
	 *
	 * @param string $key Comparison key.
	 * @return object|null
	 */
	public static function redirect_for( $key ) {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE source_hash = %s', self::table( 'redirect' ), md5( $key ) ) );
	}

	/**
	 * Save a redirect and keep the others free of chains.
	 *
	 * @param string $source Source path.
	 * @param string $target Target path.
	 * @return string Problem code of Rules::redirect_problem(), '' when saved.
	 */
	public static function save_redirect( $source, $target ) {
		global $wpdb;

		$keys = array();

		foreach ( array( Rules::key( $target ), Rules::key( explode( '?', $target, 2 )[0] ) ) as $key ) {
			if ( '' !== $target && self::redirect_for( $key ) ) {
				$keys[ $key ] = true;
			}
		}

		$problem = Rules::redirect_problem( $source, $target, $keys );

		if ( '' !== $problem ) {
			return $problem;
		}

		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (source_hash, source, target, created_at) VALUES (%s, %s, %s, %s) ON DUPLICATE KEY UPDATE target = VALUES(target)',
				self::table( 'redirect' ),
				md5( Rules::key( $source ) ),
				$source,
				$target,
				self::now()
			)
		);

		// Redirects that pointed at the new source now point straight at the new target.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, target FROM %i WHERE target LIKE %s', self::table( 'redirect' ), $wpdb->esc_like( rtrim( $source, '/' ) ) . '%' ) ) as $row ) {
			if ( Rules::key( $row->target ) === Rules::key( $source ) ) {
				self::update( 'redirect', $row->id, array( 'target' => $target ) );
			}
		}

		$wpdb->update( self::table( 'missing' ), array( 'status' => 'redirected' ), array( 'path_hash' => md5( Rules::lower( $source ) ) ) );

		return '';
	}

	/**
	 * Count a followed redirect.
	 *
	 * @param int $id Redirect.
	 * @return void
	 */
	public static function count_redirect( $id ) {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', self::table( 'redirect' ), self::now(), $id ) );
	}

	/**
	 * Delete old reports and addresses.
	 *
	 * @return void
	 */
	public static function purge() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table( 'report' ), self::now( Settings::number( 'days_reports' ) * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', self::table( 'missing' ), self::now( Settings::number( 'days_404' ) * DAY_IN_SECONDS ) ) );
	}
}
