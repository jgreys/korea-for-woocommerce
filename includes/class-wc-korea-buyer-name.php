<?php
/**
 * WooCommerce Korea - Buyer name
 *
 * @package WC_Korea
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_Korea_Buyer_Name class.
 *
 * Displays Korean names as "홍길순" in order details and order emails, whatever
 * the site language is. Only the output is changed, never the order data.
 */
class WC_Korea_Buyer_Name {

	/**
	 * Active email templates, innermost last. A nested partial temporarily
	 * suspends the outer template's greeting and introduction filters.
	 *
	 * @var array
	 */
	private $templates = array();

	/**
	 * Class constructor
	 */
	public function __construct() {
		// Addresses in order details and emails.
		add_filter( 'woocommerce_formatted_address_replacements', array( $this, 'address_replacements' ), 10, 2 );

		// Orders list.
		add_filter( 'woocommerce_admin_order_buyer_name', array( $this, 'admin_buyer_name' ), 10, 2 );

		// Emails.
		add_action( 'woocommerce_before_template_part', array( $this, 'before_template' ), 10, 4 );
		add_action( 'woocommerce_after_template_part', array( $this, 'after_template' ), 10, 0 );
		add_filter( 'woocommerce_email_get_option', array( $this, 'email_option' ), 10, 4 );
		add_filter( 'woocommerce_email_headers', array( $this, 'email_headers' ), 10, 3 );
	}

	/**
	 * Format the name in an address.
	 *
	 * @param array $replacements Address placeholders and their values.
	 * @param array $args         Address fields.
	 * @return array
	 */
	public function address_replacements( $replacements, $args ) {
		$name = WC_Korea_Helper::format_korean_name( $args['first_name'], $args['last_name'] );

		if ( '' !== $name ) {
			$replacements['{name}']       = $name;
			$replacements['{name_upper}'] = $name;
		}

		return $replacements;
	}

	/**
	 * Format the buyer name in the orders list.
	 *
	 * @param string   $buyer Buyer name.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function admin_buyer_name( $buyer, $order ) {
		$name = $this->get_billing_name( $order );

		return '' !== $name ? $name : $buyer;
	}

	/**
	 * Start formatting the billing name when an order email template is rendered.
	 *
	 * WooCommerce has no filter for the names in the email greeting and
	 * introduction, so the strings they are inserted in are filtered instead.
	 *
	 * @param string $template_name Template name.
	 * @param string $template_path Template path.
	 * @param string $located       Path of the template file.
	 * @param array  $args          Template arguments.
	 */
	public function before_template( $template_name, $template_path, $located, $args ) {
		$name = '';

		// Only the email's main template should use the billing name for its introduction.
		if ( isset( $args['order'], $args['email'] ) && $args['email'] instanceof WC_Email
			&& ( $template_name === $args['email']->template_html || $template_name === $args['email']->template_plain ) ) {
			$name = $this->get_billing_name( $args['order'] );
		}

		if ( empty( $this->templates ) ) {
			if ( '' === $name ) {
				return;
			}

			add_filter( 'gettext', array( $this, 'email_greeting' ), 10, 3 );
			add_filter( 'gettext_with_context', array( $this, 'email_full_name' ), 10, 4 );
			add_action( 'woocommerce_email_order_details', array( $this, 'end_introduction' ), 0, 0 );
		}

		$this->templates[] = array(
			'name'  => $name,
			'admin' => ! empty( $args['sent_to_admin'] ),
		);
	}

	/**
	 * Order detail callbacks can display names outside a nested template.
	 */
	public function end_introduction() {
		$this->templates[ count( $this->templates ) - 1 ]['name'] = '';
	}

	/**
	 * Stop formatting the billing name once the template is rendered.
	 */
	public function after_template() {
		if ( empty( $this->templates ) ) {
			return;
		}

		array_pop( $this->templates );

		if ( empty( $this->templates ) ) {
			remove_filter( 'gettext', array( $this, 'email_greeting' ), 10 );
			remove_filter( 'gettext_with_context', array( $this, 'email_full_name' ), 10 );
			remove_action( 'woocommerce_email_order_details', array( $this, 'end_introduction' ), 0 );
		}
	}

	/**
	 * Greet buyers by their full Korean name.
	 *
	 * @param string $translation Translated text.
	 * @param string $text        Text to translate.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function email_greeting( $translation, $text, $domain ) {
		$template = end( $this->templates );

		if ( 'woocommerce' !== $domain || 'Hi %s,' !== $text || $template['admin'] || '' === $template['name'] ) {
			return $translation;
		}

		return str_replace( array( '%1$s', '%s' ), $template['name'], $translation );
	}

	/**
	 * Use the Korean format for the billing full name.
	 *
	 * @param string $translation Translated text.
	 * @param string $text        Text to translate.
	 * @param string $context     Context information for the translators.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function email_full_name( $translation, $text, $context, $domain ) {
		$template = end( $this->templates );

		if ( 'woocommerce' !== $domain || 'full name' !== $context || '%1$s %2$s' !== $text
			|| ! $template['admin'] || '' === $template['name'] ) {
			return $translation;
		}

		return '%2$s%1$s';
	}

	/**
	 * Replace the billing name placeholder before WooCommerce expands it.
	 * This leaves literal text matching the buyer's name alone.
	 *
	 * @param mixed    $value    Filtered option value.
	 * @param WC_Email $email    Email.
	 * @param mixed    $original Original option value.
	 * @param string   $key      Option key.
	 * @return mixed
	 */
	public function email_option( $value, $email, $original, $key ) {
		$placeholder = '{order_billing_full_name}';
		if ( ! in_array( $key, array( 'subject', 'heading', 'additional_content', 'preheader' ), true )
			|| ! is_string( $value ) || false === strpos( $value, $placeholder ) || empty( $email->placeholders[ $placeholder ] ) ) {
			return $value;
		}

		$name = $this->get_billing_name( $email->object );

		return '' !== $name ? str_replace( $placeholder, $name, $value ) : $value;
	}

	/**
	 * Format the billing name in the Reply-to header of the emails sent to the shop.
	 *
	 * @param string $headers  Email headers.
	 * @param string $email_id Email ID.
	 * @param mixed  $order    Object the email is for.
	 * @return string
	 */
	public function email_headers( $headers, $email_id, $order ) {
		if ( ! in_array( $email_id, array( 'new_order', 'cancelled_order', 'failed_order' ), true ) ) {
			return $headers;
		}

		$name = $this->get_billing_name( $order );

		if ( '' === $name ) {
			return $headers;
		}

		$default = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
		$address = ' <' . sanitize_email( $order->get_billing_email() ) . '>';

		return str_replace( 'Reply-to: ' . $default . $address, 'Reply-to: ' . $name . $address, $headers );
	}

	/**
	 * Get the formatted billing name of an order.
	 *
	 * @param mixed $order Order.
	 * @return string Empty when this is not an order or the name is not Korean.
	 */
	private function get_billing_name( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return '';
		}

		return WC_Korea_Helper::format_korean_name( $order->get_billing_first_name(), $order->get_billing_last_name() );
	}

}
