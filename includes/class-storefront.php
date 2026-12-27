<?php
/**
 * The report button and dialog.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

/**
 * Product page, page not found, downloads in My account, footer and shortcode.
 */
class Storefront {

	/**
	 * A button was printed, so the dialog is needed.
	 *
	 * @var bool
	 */
	private $needed = false;

	/**
	 * Products already given a button.
	 *
	 * @var array
	 */
	private $printed = array();

	/**
	 * A block theme is rendering the classic product template.
	 *
	 * @var bool
	 */
	private $classic_template = false;

	/**
	 * The page not found button is out.
	 *
	 * @var bool
	 */
	private $notfound_done = false;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_shortcode( 'megv_report_problem', array( $this, 'shortcode' ) );

		add_action( 'woocommerce_single_product_summary', array( $this, 'summary' ), 45 );
		add_filter( 'pre_render_block', array( $this, 'watch_template' ), 10, 2 );
		add_filter( 'render_block_woocommerce/add-to-cart-form', array( $this, 'after_block' ), 1200 );
		add_filter( 'render_block_woocommerce/add-to-cart-with-options', array( $this, 'after_block' ), 1200 );

		add_filter( 'render_block_core/template-part', array( $this, 'before_footer_part' ), 10, 2 );
		add_action( 'get_footer', array( $this, 'notfound_classic' ) );

		add_action( 'woocommerce_after_account_downloads', array( $this, 'account_downloads' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_downloads' ) );

		add_action( 'wp_footer', array( $this, 'footer' ), 5 );
	}

	/**
	 * Whether the current visitor may report.
	 *
	 * @return bool
	 */
	private function allowed() {
		return Settings::on( 'guests' ) || is_user_logged_in();
	}

	/**
	 * Register the files and load them where a button is expected.
	 *
	 * @return void
	 */
	public function assets() {
		wp_register_style( 'megv-bl', plugins_url( 'assets/css/report.css', MEGV_BL_FILE ), array(), asset_version( 'assets/css/report.css' ) );
		wp_register_script( 'megv-bl', plugins_url( 'assets/js/report.js', MEGV_BL_FILE ), array(), asset_version( 'assets/js/report.js' ), true );
		wp_localize_script(
			'megv-bl',
			'megvBl',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'error' => Reports::message( 'error' ),
				'short' => Reports::message( 'short' ),
			)
		);

		if ( $this->allowed() && ( is_product() || is_404() || is_account_page() || is_order_received_page() || Settings::on( 'footer_link' ) ) ) {
			$this->enqueue();
		}
	}

	/**
	 * Load the files.
	 *
	 * @return void
	 */
	private function enqueue() {
		wp_enqueue_style( 'megv-bl' );
		wp_enqueue_script( 'megv-bl' );
	}

	/**
	 * A button that opens the dialog. Hidden until the script runs.
	 *
	 * @param string $label Text.
	 * @param array  $data  Data attributes.
	 * @param string $css   Classes.
	 * @return string
	 */
	private function button( $label, array $data = array(), $css = 'megv-bl-open' ) {
		if ( ! $this->allowed() ) {
			return '';
		}

		$this->needed = true;
		$this->enqueue();

		$attributes = '';

		foreach ( $data as $name => $value ) {
			$attributes .= ' data-' . $name . '="' . esc_attr( $value ) . '"';
		}

		return '<button type="button" class="' . esc_attr( $css ) . '" hidden' . $attributes . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * Shortcode.
	 *
	 * @return string
	 */
	public function shortcode() {
		return $this->button( __( 'Report a problem with this page', 'meg-broken-links' ) );
	}

	/**
	 * The button of the product being viewed.
	 *
	 * @return string
	 */
	private function product_button() {
		global $product;

		if ( ! Settings::on( 'product_button' ) || ! $product instanceof \WC_Product || ! is_product() || get_queried_object_id() !== $product->get_id() || isset( $this->printed[ $product->get_id() ] ) ) {
			return '';
		}

		$this->printed[ $product->get_id() ] = true;

		$html = $this->button( __( 'Report a problem with this page', 'meg-broken-links' ), array( 'product' => $product->get_id() ) );

		return '' === $html ? '' : '<div class="megv-bl-product">' . $html . '</div>';
	}

	/**
	 * Note that the classic template block is in use.
	 *
	 * @param string|null $output Output.
	 * @param array       $block  Block.
	 * @return string|null
	 */
	public function watch_template( $output, $block ) {
		if ( isset( $block['blockName'] ) && 'woocommerce/legacy-template' === $block['blockName'] ) {
			$this->classic_template = true;
		}

		return $output;
	}

	/**
	 * Classic themes.
	 *
	 * @return void
	 */
	public function summary() {
		// Block themes run this hook in places of their own; there the block filters print.
		if ( wp_is_block_theme() && ! $this->classic_template ) {
			return;
		}

		echo $this->product_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
	}

	/**
	 * Block themes.
	 *
	 * @param string $content Block.
	 * @return string
	 */
	public function after_block( $content ) {
		return $content . $this->product_button();
	}

	/**
	 * The box of the page not found page.
	 *
	 * @return string
	 */
	private function notfound_box() {
		if ( $this->notfound_done || ! is_404() || ! Settings::on( 'notfound_button' ) ) {
			return '';
		}

		$html = $this->button( __( 'Report this missing page', 'meg-broken-links' ), array( 'type' => 'broken_link' ) );

		if ( '' === $html ) {
			return '';
		}

		$this->notfound_done = true;

		return '<div class="megv-bl-notfound">' . $html . '</div>';
	}

	/**
	 * Block themes: above the footer.
	 *
	 * @param string $content Block.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public function before_footer_part( $content, $block ) {
		$slug = isset( $block['attrs']['slug'] ) ? (string) $block['attrs']['slug'] : '';

		return 0 === strpos( $slug, 'footer' ) ? $this->notfound_box() . $content : $content;
	}

	/**
	 * Classic themes: above the footer.
	 *
	 * @return void
	 */
	public function notfound_classic() {
		echo $this->notfound_box(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
	}

	/**
	 * Under the downloads of My account.
	 *
	 * A list of its own, so the downloads table keeps its width.
	 *
	 * @return void
	 */
	public function account_downloads() {
		if ( WC()->customer ) {
			$this->download_buttons( WC()->customer->get_downloadable_products() );
		}
	}

	/**
	 * Under the order details of the order received and view order pages.
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function order_downloads( $order ) {
		if ( $order instanceof \WC_Order && $order->is_download_permitted() ) {
			$this->download_buttons( $order->get_downloadable_items() );
		}
	}

	/**
	 * One button for each purchased product with files.
	 *
	 * @param array $downloads Downloads.
	 * @return void
	 */
	private function download_buttons( $downloads ) {
		if ( ! $this->allowed() || ! is_array( $downloads ) ) {
			return;
		}

		$buttons = array();

		foreach ( $downloads as $download ) {
			if ( ! isset( $download['product_id'], $download['order_id'] ) ) {
				continue;
			}

			$buttons[ $download['order_id'] . '-' . $download['product_id'] ] = $this->button(
				/* translators: %s: product name. */
				sprintf( __( 'Report a download problem: %s', 'meg-broken-links' ), wp_strip_all_tags( isset( $download['product_name'] ) ? $download['product_name'] : '' ) ),
				array(
					'type'    => 'download',
					'product' => (int) $download['product_id'],
					'order'   => (int) $download['order_id'],
					'key'     => isset( $download['order_key'] ) ? $download['order_key'] : '',
				),
				'megv-bl-open megv-bl-small'
			);
		}

		if ( $buttons ) {
			echo '<div class="megv-bl-downloads">' . implode( ' ', $buttons ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
		}
	}

	/**
	 * Fallbacks and the dialog.
	 *
	 * @return void
	 */
	public function footer() {
		echo $this->notfound_box(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().

		if ( Settings::on( 'footer_link' ) ) {
			$link = $this->button( __( 'Report a problem with this page', 'meg-broken-links' ), array(), 'megv-bl-open megv-bl-link' );

			if ( '' !== $link ) {
				echo '<div class="megv-bl-footer">' . $link . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
			}
		}

		if ( $this->needed ) {
			$this->dialog();
		}
	}

	/**
	 * One dialog for all buttons.
	 *
	 * @return void
	 */
	private function dialog() {
		$member = is_user_logged_in();
		?>
<dialog class="megv-bl-dialog" id="megv-bl-dialog" aria-labelledby="megv-bl-title">
	<form class="megv-bl-form" novalidate>
		<div class="megv-bl-head">
			<h2 id="megv-bl-title"><?php esc_html_e( 'Report a problem', 'meg-broken-links' ); ?></h2>
			<button type="button" class="megv-bl-close" aria-label="<?php esc_attr_e( 'Close', 'meg-broken-links' ); ?>">&times;</button>
		</div>
		<div class="megv-bl-fields">
			<p>
				<label for="megv-bl-type"><?php esc_html_e( 'What is wrong?', 'meg-broken-links' ); ?></label>
				<select id="megv-bl-type" name="type">
					<?php foreach ( Reports::types() as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="megv-bl-message"><?php esc_html_e( 'Describe the problem', 'meg-broken-links' ); ?></label>
				<textarea id="megv-bl-message" name="message" rows="4" maxlength="<?php echo esc_attr( Rules::MAX_MESSAGE ); ?>" required aria-describedby="megv-bl-status"></textarea>
			</p>
			<?php if ( ! $member && Settings::on( 'ask_email' ) ) : ?>
				<p>
					<label for="megv-bl-email"><?php esc_html_e( 'Your e-mail address (optional)', 'meg-broken-links' ); ?></label>
					<input type="email" id="megv-bl-email" name="email" maxlength="100" autocomplete="email" class="input-text">
				</p>
				<p class="megv-bl-consent">
					<label><input type="checkbox" name="consent" value="1"> <span><?php echo esc_html( Settings::consent_text() ); ?></span></label>
				</p>
			<?php endif; ?>
			<p class="megv-bl-trap" aria-hidden="true">
				<label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
			</p>
		</div>
		<p class="megv-bl-status" id="megv-bl-status" role="status"></p>
		<p class="megv-bl-actions">
			<button type="submit" class="button wp-element-button megv-bl-send"><?php esc_html_e( 'Send report', 'meg-broken-links' ); ?></button>
		</p>
	</form>
</dialog>
		<?php
	}
}
