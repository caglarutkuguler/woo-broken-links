<?php
/**
 * WooCommerce > Link reports.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the GET parameters only choose what is shown.

/**
 * One screen with four tabs. Everything that changes data goes through handle().
 */
class Admin {

	const PAGE = 'megv-bl';

	const PER_PAGE = 20;

	const CAP = 'manage_woocommerce';

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_megv_bl', array( $this, 'handle' ) );
	}

	/**
	 * Menu entry with the number of open reports.
	 *
	 * @return void
	 */
	public function menu() {
		$title = __( 'Link reports', 'meg-broken-links' );
		$open  = current_user_can( self::CAP ) ? Store::count( 'report', 'status', 'open' ) : 0;
		$badge = $open ? ' <span class="awaiting-mod"><span>' . esc_html( number_format_i18n( $open ) ) . '</span></span>' : '';

		add_submenu_page( 'woocommerce', $title, $title . $badge, self::CAP, self::PAGE, array( $this, 'screen' ) );
	}

	/**
	 * Address of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args More parameters.
	 * @return string
	 */
	public static function url( $tab = 'reports', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * A parameter of the address.
	 *
	 * @param string $key Name.
	 * @return string
	 */
	private static function arg( $key ) {
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * A posted text.
	 *
	 * @param string $key Name.
	 * @return string
	 */
	private static function posted( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in handle(), sanitized below.
		$value = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';

		// Paths keep their percent signs; Rules decides what is acceptable.
		if ( 'source' === $key || 'target' === $key ) {
			return Rules::cut( Rules::clean( trim( $value ) ), Rules::MAX_PATH );
		}

		return 'note' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Start a form that posts an action.
	 *
	 * @param string $action Action.
	 * @param array  $hidden Hidden fields.
	 * @param string $id     Form id.
	 * @return void
	 */
	private static function open_form( $action, array $hidden = array(), $id = '' ) {
		printf( '<form method="post" action="%s"%s style="display:inline">', esc_url( admin_url( 'admin-post.php' ) ), $id ? ' id="' . esc_attr( $id ) . '"' : '' );
		wp_nonce_field( 'megv_bl', '_megv_bl', false );
		wp_referer_field();

		foreach ( array_merge(
			array(
				'action' => 'megv_bl',
				'do'     => $action,
			),
			$hidden
		) as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/**
	 * A small button form.
	 *
	 * @param string $action Action.
	 * @param array  $hidden Fields.
	 * @param string $label  Text.
	 * @param string $css    Class.
	 * @return void
	 */
	private static function action_button( $action, array $hidden, $label, $css = 'button button-small' ) {
		self::open_form( $action, $hidden );
		printf( '<button type="submit" class="%s">%s</button></form> ', esc_attr( $css ), esc_html( $label ) );
	}

	/**
	 * Change data.
	 *
	 * @return void
	 */
	public function handle() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'meg-broken-links' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'megv_bl', '_megv_bl' );

		$action = self::posted( 'do' );
		$id     = Rules::id( self::posted( 'id' ) );
		$notice = 'saved';

		switch ( $action ) {
			case 'report':
				$status = self::posted( 'status' );

				if ( in_array( $status, Rules::STATUSES, true ) ) {
					Store::update(
						'report',
						$id,
						array(
							'status'     => $status,
							'note'       => Rules::cut( self::posted( 'note' ), 2000 ),
							'updated_at' => Store::now(),
						)
					);
				}
				break;

			case 'bulk':
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
				$ids  = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_slice( array_map( array( Rules::class, 'id' ), wp_unslash( $_POST['ids'] ) ), 0, 100 ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rules::id() accepts digits only.
				$bulk = self::posted( 'bulk' );

				foreach ( array_filter( $ids ) as $one ) {
					if ( 'delete' === $bulk ) {
						Store::delete( 'report', $one );
					} elseif ( in_array( $bulk, Rules::STATUSES, true ) ) {
						Store::update(
							'report',
							$one,
							array(
								'status'     => $bulk,
								'updated_at' => Store::now(),
							)
						);
					}
				}
				break;

			case 'redirect':
				$source = self::posted( 'source' );
				$source = '' !== $source && '/' !== $source[0] && ! preg_match( '#^https?://#i', $source ) ? '/' . $source : $source;

				// A full address of this site is accepted for the old address too.
				if ( preg_match( '#^https?://#i', $source ) ) {
					$source = Rules::internal_target( $source, home_url() );
				}

				if ( '' !== $source ) {
					$split  = Rules::split( $source );
					$source = $split[0] . ( '' !== $split[1] ? '?' . $split[1] : '' );
				}

				$problem = Store::save_redirect( $source, Rules::internal_target( self::posted( 'target' ), home_url() ) );
				$notice  = '' === $problem ? 'redirected' : 'redirect_' . $problem;
				break;

			case 'ignore':
				Store::update( 'missing', $id, array( 'status' => 'ignored' ) );
				break;

			case 'delete_missing':
				Store::delete( 'missing', $id );
				break;

			case 'delete_redirect':
				$row = Store::row( 'redirect', $id );
				Store::delete( 'redirect', $id );
				if ( $row ) {
					global $wpdb;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table.
					$wpdb->update( Store::table( 'missing' ), array( 'status' => 'new' ), array( 'path_hash' => md5( Rules::lower( $row->source ) ) ) );
				}
				break;

			case 'scan':
				Scanner::start();
				break;

			case 'stop':
				Scanner::stop();
				break;
		}

		$back = wp_get_referer();
		$back = $back ? remove_query_arg( array( 'megv_bl_notice', 'source', 'target' ), $back ) : self::url();

		wp_safe_redirect( add_query_arg( 'megv_bl_notice', $notice, $back ) );
		exit;
	}

	/**
	 * Result of the last action.
	 *
	 * @return void
	 */
	private function notice() {
		$notices = array(
			'saved'           => __( 'Saved.', 'meg-broken-links' ),
			'redirected'      => __( 'Redirect saved. It applies while the old address is not found.', 'meg-broken-links' ),
			'redirect_home'   => __( 'Enter the old address. The home page cannot be redirected.', 'meg-broken-links' ),
			'redirect_masked' => __( 'This address has hidden parts, so it cannot be redirected.', 'meg-broken-links' ),
			'redirect_target' => __( 'The new address must be a page of this site, such as /shop.', 'meg-broken-links' ),
			'redirect_same'   => __( 'The old and the new address are the same.', 'meg-broken-links' ),
			'redirect_chain'  => __( 'The new address is redirected itself. Enter the final address.', 'meg-broken-links' ),
		);
		$code    = self::arg( 'megv_bl_notice' );

		if ( isset( $notices[ $code ] ) ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( 0 === strpos( $code, 'redirect_' ) ? 'error' : 'success' ),
				esc_html( $notices[ $code ] )
			);
		}
	}

	/**
	 * The screen.
	 *
	 * @return void
	 */
	public function screen() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		$tabs = array(
			'reports'   => __( 'Reports', 'meg-broken-links' ),
			'missing'   => __( 'Page not found log', 'meg-broken-links' ),
			'redirects' => __( 'Redirects', 'meg-broken-links' ),
			'check'     => __( 'Link check', 'meg-broken-links' ),
		);
		$tab  = isset( $tabs[ self::arg( 'tab' ) ] ) ? self::arg( 'tab' ) : 'reports';

		echo '<div class="wrap"><h1>' . esc_html__( 'Link reports', 'meg-broken-links' ) . '</h1>';
		$this->notice();
		echo '<nav class="nav-tab-wrapper">';

		foreach ( $tabs as $key => $label ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $key === $tab ? ' nav-tab-active' : '', esc_url( self::url( $key ) ), esc_html( $label ) );
		}

		echo '</nav><style>.megv-bl-table td{vertical-align:top;overflow-wrap:anywhere}.megv-bl-table textarea{width:100%}@media(max-width:782px){.megv-bl-table,.megv-bl-table tbody,.megv-bl-table tr,.megv-bl-table td{display:block;width:auto!important}.megv-bl-table thead{display:none}.megv-bl-table td[data-label]:before{content:attr(data-label);display:block;font-weight:600}}</style>';

		$this->{'tab_' . $tab}();

		echo '</div>';
	}

	/**
	 * The page of a list, never outside it.
	 *
	 * @param int $total Rows.
	 * @return int
	 */
	private static function paged( $total ) {
		return max( 1, min( Rules::id( self::arg( 'paged' ) ), (int) ceil( $total / self::PER_PAGE ) ) );
	}

	/**
	 * Page links.
	 *
	 * @param int    $total Rows.
	 * @param int    $page  Current page.
	 * @param string $tab   Tab.
	 * @param array  $args  Kept parameters.
	 * @return void
	 */
	private function pages( $total, $page, $tab, array $args = array() ) {
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', self::url( $tab, $args ) ),
				'format'  => '',
				'current' => $page,
				'total'   => max( 1, (int) ceil( $total / self::PER_PAGE ) ),
			)
		);

		echo '<div class="tablenav"><div class="tablenav-pages">';
		/* translators: %s: number of rows. */
		echo '<span class="displaying-num">' . esc_html( sprintf( _n( '%s item', '%s items', $total, 'meg-broken-links' ), number_format_i18n( $total ) ) ) . '</span> ';
		echo wp_kses_post( (string) $links );
		echo '</div></div>';
	}

	/**
	 * A table head.
	 *
	 * @param string[] $columns Titles.
	 * @return void
	 */
	private function head( array $columns ) {
		echo '<table class="widefat striped megv-bl-table"><thead><tr>';

		foreach ( $columns as $column ) {
			echo '<th scope="col">' . esc_html( $column ) . '</th>';
		}

		echo '</tr></thead><tbody>';
	}

	/**
	 * A date in the shop's time zone.
	 *
	 * @param string $utc Stored date.
	 * @return string
	 */
	private static function date( $utc ) {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $utc . ' UTC' ) );
	}

	/**
	 * A link to a path of this site.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function path_link( $path ) {
		return sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( home_url( $path ) ), esc_html( $path ) );
	}

	/**
	 * Reports.
	 *
	 * @return void
	 */
	private function tab_reports() {
		$statuses = Reports::statuses();
		$types    = Reports::types();
		$status   = isset( $statuses[ self::arg( 'status' ) ] ) ? self::arg( 'status' ) : '';
		$total    = '' === $status ? Store::count( 'report' ) : Store::count( 'report', 'status', $status );
		$page     = self::paged( $total );

		echo '<ul class="subsubsub">';
		printf( '<li><a href="%s">%s</a></li>', esc_url( self::url() ), esc_html__( 'All', 'meg-broken-links' ) );

		foreach ( $statuses as $key => $label ) {
			printf( '<li> | <a href="%s"%s>%s (%s)</a></li>', esc_url( self::url( 'reports', array( 'status' => $key ) ) ), $key === $status ? ' class="current"' : '', esc_html( $label ), esc_html( number_format_i18n( Store::count( 'report', 'status', $key ) ) ) );
		}

		echo '</ul><br class="clear">';

		if ( ! $total ) {
			echo '<p>' . esc_html__( 'No reports.', 'meg-broken-links' ) . '</p>';
			return;
		}

		self::open_form( 'bulk', array(), 'megv-bl-bulk' );
		echo '<label class="screen-reader-text" for="megv-bl-bulk-action">' . esc_html__( 'Bulk action', 'meg-broken-links' ) . '</label><select name="bulk" id="megv-bl-bulk-action"><option value="">' . esc_html__( 'Bulk actions', 'meg-broken-links' ) . '</option>';

		foreach ( $statuses as $key => $label ) {
			/* translators: %s: status. */
			printf( '<option value="%s">%s</option>', esc_attr( $key ), esc_html( sprintf( __( 'Set to: %s', 'meg-broken-links' ), $label ) ) );
		}

		echo '<option value="delete">' . esc_html__( 'Delete', 'meg-broken-links' ) . '</option></select> <button type="submit" class="button">' . esc_html__( 'Apply', 'meg-broken-links' ) . '</button></form>';

		$this->head( array( __( 'Report', 'meg-broken-links' ), __( 'Message', 'meg-broken-links' ), __( 'About', 'meg-broken-links' ), __( 'Status and note', 'meg-broken-links' ) ) );

		foreach ( Store::page( 'report', $status, 'created_at', $page, self::PER_PAGE ) as $row ) {
			$user = $row->user_id ? get_userdata( (int) $row->user_id ) : false;

			echo '<tr><td>';
			/* translators: %d: report number. */
			printf( '<label><input type="checkbox" name="ids[]" value="%d" form="megv-bl-bulk"> <strong>%s</strong></label><br>', (int) $row->id, esc_html( sprintf( __( 'Report #%d', 'meg-broken-links' ), $row->id ) ) );
			echo esc_html( isset( $types[ $row->type ] ) ? $types[ $row->type ] : $row->type ) . '<br>' . esc_html( self::date( $row->created_at ) ) . '<br>';
			echo esc_html( $user ? $user->display_name : __( 'Guest', 'meg-broken-links' ) );

			$email = $user ? $user->user_email : $row->email;

			if ( '' !== $email ) {
				printf( '<br><a href="%s">%s</a>', esc_url( Rules::mailto( $email ) ), esc_html__( 'Reply by e-mail', 'meg-broken-links' ) );
			}

			echo '</td><td data-label="' . esc_attr__( 'Message', 'meg-broken-links' ) . '">' . nl2br( esc_html( $row->message ) );

			if ( $row->repeats ) {
				/* translators: %s: number. */
				echo '<br><em>' . esc_html( sprintf( _n( 'Received %s more time', 'Received %s more times', (int) $row->repeats, 'meg-broken-links' ), number_format_i18n( $row->repeats ) ) ) . '</em>';
			}

			echo '</td><td data-label="' . esc_attr__( 'About', 'meg-broken-links' ) . '">';

			if ( $row->product_id ) {
				$name = get_the_title( (int) $row->product_id );
				$link = get_edit_post_link( (int) $row->product_id );
				/* translators: %d: product number. */
				$name = '' !== $name ? $name : sprintf( __( 'Product #%d', 'meg-broken-links' ), $row->product_id );
				echo $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( wp_strip_all_tags( $name ) ) . '</a><br>' : esc_html( wp_strip_all_tags( $name ) ) . '<br>';
			}

			if ( $row->order_id ) {
				$order = wc_get_order( (int) $row->order_id );

				if ( $order ) {
					/* translators: %s: order number. */
					printf( '<a href="%s">%s</a><br>', esc_url( $order->get_edit_order_url() ), esc_html( sprintf( __( 'Order #%s', 'meg-broken-links' ), $order->get_order_number() ) ) );
				}
			}

			if ( '' !== $row->page_path ) {
				echo wp_kses_post( self::path_link( $row->page_path ) );
			}

			echo '</td><td data-label="' . esc_attr__( 'Status and note', 'meg-broken-links' ) . '">';
			self::open_form( 'report', array( 'id' => $row->id ) );
			printf( '<label class="screen-reader-text" for="megv-bl-status-%1$d">%2$s</label><select name="status" id="megv-bl-status-%1$d">', (int) $row->id, esc_html__( 'Status', 'meg-broken-links' ) );

			foreach ( $statuses as $key => $label ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $key, $row->status, false ), esc_html( $label ) );
			}

			printf( '</select><br><label class="screen-reader-text" for="megv-bl-note-%1$d">%2$s</label><textarea name="note" id="megv-bl-note-%1$d" rows="2" maxlength="2000" placeholder="%2$s">%3$s</textarea><br>', (int) $row->id, esc_attr__( 'Internal note', 'meg-broken-links' ), esc_textarea( $row->note ) );
			echo '<button type="submit" class="button">' . esc_html__( 'Save', 'meg-broken-links' ) . '</button></form></td></tr>';
		}

		echo '</tbody></table>';
		$this->pages( $total, $page, 'reports', $status ? array( 'status' => $status ) : array() );
	}

	/**
	 * Addresses not found.
	 *
	 * @return void
	 */
	private function tab_missing() {
		$total = Store::count( 'missing' );
		$page  = self::paged( $total );

		echo '<p>' . esc_html__( 'Most visited first. "From this site" counts visits that came from one of your own pages: fix those first.', 'meg-broken-links' ) . '</p>';

		if ( ! $total ) {
			echo '<p>' . esc_html__( 'Nothing logged yet.', 'meg-broken-links' ) . '</p>';
			return;
		}

		$states = array(
			'new'        => __( 'New', 'meg-broken-links' ),
			'redirected' => __( 'Redirected', 'meg-broken-links' ),
			'ignored'    => __( 'Ignored', 'meg-broken-links' ),
			'fixed'      => __( 'Fixed', 'meg-broken-links' ),
		);

		$this->head( array( __( 'Address', 'meg-broken-links' ), __( 'Visits', 'meg-broken-links' ), __( 'Last visit', 'meg-broken-links' ), __( 'Action', 'meg-broken-links' ) ) );

		foreach ( Store::page( 'missing', '', 'hits', $page, self::PER_PAGE ) as $row ) {
			echo '<tr><td><strong>' . esc_html( $row->path ) . '</strong>';

			if ( '' !== $row->referrer ) {
				/* translators: %s: address of the referring page. */
				echo '<br><span class="description">' . esc_html( sprintf( __( 'Last linked from %s', 'meg-broken-links' ), $row->referrer ) ) . '</span>';
			}

			echo '</td><td data-label="' . esc_attr__( 'Visits', 'meg-broken-links' ) . '">';
			/* translators: 1: visits by people, 2: visits by robots, 3: visits from this site. */
			echo esc_html( sprintf( __( 'People %1$s, robots %2$s, from this site %3$s', 'meg-broken-links' ), number_format_i18n( $row->hits ), number_format_i18n( $row->bot_hits ), number_format_i18n( $row->internal_hits ) ) );
			echo '</td><td data-label="' . esc_attr__( 'Last visit', 'meg-broken-links' ) . '">' . esc_html( self::date( $row->last_seen ) ) . '<br>' . esc_html( isset( $states[ $row->status ] ) ? $states[ $row->status ] : $row->status ) . '</td><td>';

			$masked = (bool) preg_match( '/\{(email|token|number|hidden)\}/', $row->path );

			if ( 'redirected' !== $row->status && ! $masked ) {
				$suggestion = Suggestions::for_path( $row->path );

				if ( $suggestion ) {
					self::action_button(
						'redirect',
						array(
							'source' => $row->path,
							'target' => $suggestion['target'],
						),
						/* translators: %s: product or category name. */
						sprintf( __( 'Redirect to "%s"', 'meg-broken-links' ), wp_strip_all_tags( $suggestion['label'] ) ),
						'button button-small button-primary'
					);
				}

				printf( '<a class="button button-small" href="%s">%s</a> ', esc_url( self::url( 'redirects', array( 'source' => rawurlencode( $row->path ) ) ) ), esc_html__( 'Redirect…', 'meg-broken-links' ) );
			}

			if ( 'new' === $row->status ) {
				self::action_button( 'ignore', array( 'id' => $row->id ), __( 'Ignore', 'meg-broken-links' ) );
			}

			self::action_button( 'delete_missing', array( 'id' => $row->id ), __( 'Delete', 'meg-broken-links' ) );
			echo '</td></tr>';
		}

		echo '</tbody></table>';
		$this->pages( $total, $page, 'missing' );
	}

	/**
	 * Redirects.
	 *
	 * @return void
	 */
	private function tab_redirects() {
		$total  = Store::count( 'redirect' );
		$page   = self::paged( $total );
		$source = isset( $_GET['source'] ) && is_string( $_GET['source'] ) ? Rules::cut( Rules::clean( wp_unslash( $_GET['source'] ) ), Rules::MAX_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned, and escaped on output.

		echo '<p>' . esc_html__( 'A permanent (301) redirect from an address that is not found to a page of this site. Existing pages are never redirected.', 'meg-broken-links' ) . '</p>';
		self::open_form( 'redirect' );
		echo '<p><label for="megv-bl-source">' . esc_html__( 'Old address', 'meg-broken-links' ) . '</label><br><input type="text" class="regular-text" id="megv-bl-source" name="source" required placeholder="/product/old-name" value="' . esc_attr( $source ) . '"></p>';
		echo '<p><label for="megv-bl-target">' . esc_html__( 'New address on this site', 'meg-broken-links' ) . '</label><br><input type="text" class="regular-text" id="megv-bl-target" name="target" required placeholder="/shop"></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Add redirect', 'meg-broken-links' ) . '</button></p></form>';

		if ( ! $total ) {
			return;
		}

		$this->head( array( __( 'Old address', 'meg-broken-links' ), __( 'New address', 'meg-broken-links' ), __( 'Used', 'meg-broken-links' ), __( 'Action', 'meg-broken-links' ) ) );

		foreach ( Store::page( 'redirect', '', 'id', $page, self::PER_PAGE ) as $row ) {
			echo '<tr><td><strong>' . esc_html( $row->source ) . '</strong></td>';
			echo '<td data-label="' . esc_attr__( 'New address', 'meg-broken-links' ) . '">' . wp_kses_post( self::path_link( $row->target ) ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Used', 'meg-broken-links' ) . '">' . esc_html( number_format_i18n( $row->hits ) ) . '</td><td>';
			self::action_button( 'delete_redirect', array( 'id' => $row->id ), __( 'Delete', 'meg-broken-links' ) );
			echo '</td></tr>';
		}

		echo '</tbody></table>';
		$this->pages( $total, $page, 'redirects' );
	}

	/**
	 * Link check.
	 *
	 * @return void
	 */
	private function tab_check() {
		global $wpdb;

		$state = Scanner::state();

		echo '<p>' . esc_html(
			Settings::on( 'external' )
				? __( 'Links and images of published product descriptions and the files of downloadable products are checked, including addresses on other sites.', 'meg-broken-links' )
				: __( 'Links and images of published product descriptions and the files of downloadable products are checked. Addresses on other sites are not contacted.', 'meg-broken-links' )
		) . '</p>';

		if ( $state['running'] ) {
			/* translators: 1: products read, 2: addresses checked. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Running: %1$s products read, %2$s addresses checked. Reload to see progress.', 'meg-broken-links' ), number_format_i18n( $state['products'] ), number_format_i18n( $state['checked'] ) ) ) . '</strong></p>';
			self::action_button( 'stop', array(), __( 'Stop', 'meg-broken-links' ), 'button' );
		} else {
			if ( $state['finished'] ) {
				/* translators: 1: date, 2: products read, 3: addresses checked. */
				echo '<p>' . esc_html( sprintf( __( 'Last check finished %1$s: %2$s products, %3$s addresses.', 'meg-broken-links' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $state['finished'] ), number_format_i18n( $state['products'] ), number_format_i18n( $state['checked'] ) ) ) . '</p>';
			}

			self::action_button( 'scan', array(), __( 'Check now', 'meg-broken-links' ), 'button button-primary' );
		}

		if ( $state['capped'] ) {
			echo '<p>' . esc_html__( 'The list is full; not every address was checked.', 'meg-broken-links' ) . '</p>';
		}

		$table = Store::table( 'link' );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE state IN ('missing','error','silent')", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$page  = self::paged( $total );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE state IN ('missing','error','silent') ORDER BY product_id, id LIMIT %d OFFSET %d", $table, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( ! $total ) {
			if ( $state['finished'] && ! $state['running'] ) {
				echo '<p>' . esc_html__( 'No broken links found.', 'meg-broken-links' ) . '</p>';
			}
			return;
		}

		$this->head( array( __( 'Product', 'meg-broken-links' ), __( 'Address', 'meg-broken-links' ), __( 'Where', 'meg-broken-links' ), __( 'Result', 'meg-broken-links' ) ) );

		foreach ( $rows as $row ) {
			$link   = get_edit_post_link( (int) $row->product_id );
			$name   = wp_strip_all_tags( get_the_title( (int) $row->product_id ) );
			$result = array(
				'missing' => __( 'Not found', 'meg-broken-links' ),
				'error'   => __( 'Server error or redirect loop', 'meg-broken-links' ),
				'silent'  => __( 'No answer', 'meg-broken-links' ),
			);

			echo '<tr><td>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Address', 'meg-broken-links' ) . '">' . esc_html( $row->url ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Where', 'meg-broken-links' ) . '">' . esc_html( 'download' === $row->place ? __( 'Download file', 'meg-broken-links' ) : __( 'Description', 'meg-broken-links' ) ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Result', 'meg-broken-links' ) . '">' . esc_html( $result[ $row->state ] . ( $row->code > 310 ? ' (' . $row->code . ')' : '' ) ) . '</td></tr>';
		}

		echo '</tbody></table>';
		$this->pages( $total, $page, 'check' );
	}
}
