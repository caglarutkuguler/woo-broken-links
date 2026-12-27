<?php
/**
 * Base of the two e-mails to the shop.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

/**
 * A short list of lines and a link to the screen.
 */
abstract class Shop_Email extends \WC_Email {

	/**
	 * Lines of the message.
	 *
	 * @var string[]
	 */
	protected $lines = array();

	/**
	 * Common set up.
	 */
	public function __construct() {
		parent::__construct();

		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Example lines for the preview of the e-mail settings.
	 *
	 * @return string[]
	 */
	abstract protected function sample();

	/**
	 * Lines to print.
	 *
	 * @return string[]
	 */
	private function lines() {
		return $this->lines ? $this->lines : $this->sample();
	}

	/**
	 * Send to the shop.
	 *
	 * @return void
	 */
	protected function deliver() {
		$this->setup_locale();

		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();
	}

	/**
	 * HTML body.
	 *
	 * @return string
	 */
	public function get_content_html() {
		ob_start();
		do_action( 'woocommerce_email_header', $this->get_heading(), $this );

		foreach ( $this->lines() as $line ) {
			echo '<p>' . nl2br( esc_html( $line ) ) . '</p>';
		}

		printf( '<p><a href="%s">%s</a></p>', esc_url( Admin::url() ), esc_html__( 'Open the reports', 'meg-broken-links' ) );
		do_action( 'woocommerce_email_footer', $this );

		return ob_get_clean();
	}

	/**
	 * Plain body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wp_strip_all_tags( $this->get_heading() ) . "\n\n" . wp_strip_all_tags( implode( "\n", $this->lines() ) ) . "\n\n" . esc_url_raw( Admin::url() ) . "\n";
	}

	/**
	 * Settings fields.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		parent::init_form_fields();

		unset( $this->form_fields['additional_content'], $this->form_fields['cc'], $this->form_fields['bcc'], $this->form_fields['preheader'] );

		$this->form_fields = array_merge(
			array_slice( $this->form_fields, 0, 1, true ),
			array(
				'recipient' => array(
					'title'       => __( 'Recipients', 'meg-broken-links' ),
					'type'        => 'text',
					/* translators: %s: e-mail address. */
					'description' => sprintf( __( 'Separate several addresses with commas. Empty: %s.', 'meg-broken-links' ), get_option( 'admin_email' ) ),
					'default'     => '',
					'placeholder' => get_option( 'admin_email' ),
				),
			),
			array_slice( $this->form_fields, 1, null, true )
		);
	}

	/**
	 * Recipient, falling back to the site address when the field is empty.
	 *
	 * @return string
	 */
	public function get_recipient() {
		if ( '' === trim( (string) $this->recipient ) ) {
			$this->recipient = get_option( 'admin_email' );
		}

		return parent::get_recipient();
	}
}
