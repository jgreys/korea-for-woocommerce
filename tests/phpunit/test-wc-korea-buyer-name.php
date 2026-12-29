<?php
/**
 * These tests make assertions against class WC_Korea_Buyer_Name.
 *
 * @package WC_Korea_Test/Tests/Buyer_Name
 */

/**
 * WC_Korea_Buyer_Name_Test class.
 */
class WC_Korea_Buyer_Name_Test extends WP_UnitTestCase {

	/**
	 * Register WooCommerce's email hooks before WordPress snapshots them for each test.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		WC()->mailer();
	}

	/**
	 * Create a fictional order.
	 *
	 * @param string $first_name Given name.
	 * @param string $last_name  Family name.
	 * @param array  $props      Other order props.
	 * @return WC_Order
	 */
	private function create_order( $first_name, $last_name, $props = array() ) {
		$order = new WC_Order();
		$order->set_props(
			array_merge(
				array(
					'billing_first_name'  => $first_name,
					'billing_last_name'   => $last_name,
					'billing_address_1'   => '1 Example-ro',
					'billing_country'     => 'KR',
					'billing_email'       => 'buyer@example.com',
					'shipping_first_name' => $first_name,
					'shipping_last_name'  => $last_name,
					'shipping_address_1'  => '1 Example-ro',
					'shipping_country'    => 'KR',
				),
				$props
			)
		);
		$order->save();

		return $order;
	}

	/**
	 * Get an email about an order, without sending it.
	 *
	 * @param string   $class Email class.
	 * @param WC_Order $order Order.
	 * @return WC_Email
	 */
	private function get_email( $class, $order ) {
		$email         = clone WC()->mailer()->emails[ $class ];
		$email->object = $order;

		return $email;
	}

	/**
	 * Get the lines of text of an email.
	 *
	 * @param string   $class Email class.
	 * @param WC_Order $order Order.
	 * @param string   $type  Email type, html or plain.
	 * @return string[]
	 */
	private function get_email_lines( $class, $order, $type ) {
		$email   = $this->get_email( $class, $order );
		$content = 'plain' === $type ? $email->get_content_plain() : $email->get_content_html();
		$content = preg_replace( '#<br\s*/?>|</(?:p|td|div|address)>#', "\n", $content );

		return array_map( 'trim', explode( "\n", wp_strip_all_tags( $content ) ) );
	}

	/**
	 * Use the format of the Korean language pack of WooCommerce for full names.
	 */
	private function use_korean_translations() {
		add_filter(
			'gettext_with_context',
			function( $translation, $text, $context ) {
				return 'full name' === $context ? '%2$s%1$s' : $translation;
			},
			5,
			3
		);
		add_filter(
			'gettext',
			function( $translation, $text ) {
				return 'Hi %s,' === $text ? '%s님,' : $translation;
			},
			5,
			2
		);
	}

	/**
	 * Names, and how they are expected to be formatted. Empty when they are not Korean.
	 */
	public static function names() {
		return array(
			'issue example'         => array( '길순', '홍', '홍길순' ),
			'two syllables surname' => array( '길순', '남궁', '남궁길순' ),
			'one syllable name'     => array( '산', '허', '허산' ),
			'surrounding spaces'    => array( ' 길순 ', ' 홍 ', '홍길순' ),
			'space in given name'   => array( '길 순', '홍', '홍길 순' ),
			'romanized'             => array( 'Gildong', 'Hong', '' ),
			'mixed, Korean surname' => array( 'Gildong', '홍', '' ),
			'mixed, Korean name'    => array( '길순', 'Hong', '' ),
			'mixed in one part'     => array( '길순Kim', '홍', '' ),
			'hanja'                 => array( '吉順', '洪', '' ),
			'japanese'              => array( 'はなこ', '山田', '' ),
			'given name only'       => array( '길순', '', '' ),
			'family name only'      => array( '', '홍', '' ),
			'empty'                 => array( '', '', '' ),
			'null'                  => array( null, null, '' ),
			'digits'                => array( '길순2', '홍', '' ),
			'invalid utf-8'         => array( "\xED\x99", '홍', '' ),
		);
	}

	/**
	 * @dataProvider names
	 */
	public function test_format_korean_name( $first_name, $last_name, $expected ) {
		$this->assertSame( $expected, WC_Korea_Helper::format_korean_name( $first_name, $last_name ) );
	}

	public function test_address() {
		$order = $this->create_order( '길순', '홍' );

		$this->assertStringStartsWith( '홍길순<br/>', $order->get_formatted_billing_address() );
		$this->assertStringStartsWith( '홍길순<br/>', $order->get_formatted_shipping_address() );
	}

	/**
	 * The name matters, not the country. France uses {name}, as Korea does.
	 */
	public function test_address_abroad() {
		$order = $this->create_order( '길순', '홍', array( 'billing_country' => 'FR' ) );

		$this->assertStringStartsWith( '홍길순<br/>', $order->get_formatted_billing_address() );
	}

	public function test_address_with_korean_translations() {
		$this->use_korean_translations();

		$this->assertStringStartsWith( '홍길순<br/>', $this->create_order( '길순', '홍' )->get_formatted_billing_address() );
	}

	/**
	 * Names which are not Korean are left as WooCommerce formats them.
	 */
	public function test_other_addresses_are_unchanged() {
		$this->assertStringStartsWith( 'Gildong Hong<br/>', $this->create_order( 'Gildong', 'Hong' )->get_formatted_billing_address() );
		$this->assertStringStartsWith( 'Gildong 홍<br/>', $this->create_order( 'Gildong', '홍' )->get_formatted_billing_address() );
		$this->assertStringStartsWith( '길순<br/>', $this->create_order( '길순', '' )->get_formatted_billing_address() );
		$this->assertStringStartsWith( '홍<br/>', $this->create_order( '', '홍' )->get_formatted_billing_address() );
	}

	public function test_order_details() {
		$html = wc_get_template_html(
			'order/order-details-customer.php',
			array(
				'order'         => $this->create_order( '길순', '홍' ),
				'show_shipping' => true,
			)
		);

		$this->assertStringContainsString( '홍길순', $html );
		$this->assertStringNotContainsString( '길순 홍', $html );
	}

	public function test_admin_orders_list() {
		$this->assertSame( '홍길순', apply_filters( 'woocommerce_admin_order_buyer_name', '길순 홍', $this->create_order( '길순', '홍' ) ) );
		$this->assertSame( 'Gildong Hong', apply_filters( 'woocommerce_admin_order_buyer_name', 'Gildong Hong', $this->create_order( 'Gildong', 'Hong' ) ) );
	}

	public static function email_types() {
		return array(
			'html'  => array( 'html' ),
			'plain' => array( 'plain' ),
		);
	}

	/**
	 * @dataProvider email_types
	 */
	public function test_customer_email( $type ) {
		$lines = $this->get_email_lines( 'WC_Email_Customer_Processing_Order', $this->create_order( '길순', '홍' ), $type );

		$this->assertContains( 'Hi 홍길순,', $lines );
		$this->assertContains( '홍길순', $lines );
		$this->assertStringNotContainsString( '길순 홍', implode( "\n", $lines ) );
	}

	/**
	 * @dataProvider email_types
	 */
	public function test_customer_email_with_korean_translations( $type ) {
		$this->use_korean_translations();
		$lines = $this->get_email_lines( 'WC_Email_Customer_Processing_Order', $this->create_order( '길순', '홍' ), $type );

		$this->assertContains( '홍길순님,', $lines );
		$this->assertStringNotContainsString( '홍홍', implode( "\n", $lines ) );
	}

	/**
	 * @dataProvider email_types
	 */
	public function test_admin_email( $type ) {
		$text = implode( "\n", $this->get_email_lines( 'WC_Email_New_Order', $this->create_order( '길순', '홍' ), $type ) );

		$this->assertStringContainsString( 'from 홍길순:', $text );
		$this->assertStringNotContainsString( '길순 홍', $text );
	}

	/**
	 * @dataProvider email_types
	 */
	public function test_other_emails_are_unchanged( $type ) {
		$romanized = $this->create_order( 'Gildong', 'Hong' );

		$this->assertContains( 'Hi Gildong,', $this->get_email_lines( 'WC_Email_Customer_Processing_Order', $romanized, $type ) );
		$this->assertStringContainsString( 'from Gildong Hong:', implode( "\n", $this->get_email_lines( 'WC_Email_New_Order', $romanized, $type ) ) );
		$this->assertContains( 'Hi 길순,', $this->get_email_lines( 'WC_Email_Customer_Processing_Order', $this->create_order( '길순', '' ), $type ) );
	}

	/**
	 * The shipping recipient can differ from the buyer.
	 *
	 * @dataProvider email_types
	 */
	public function test_shipping_name_is_formatted_separately( $type ) {
		$order = $this->create_order(
			'길순',
			'홍',
			array(
				'shipping_first_name' => 'Jane',
				'shipping_last_name'  => 'Doe',
				'shipping_address_1'  => '2 Example Street',
			)
		);
		$shipping = new WC_Order_Item_Shipping();
		$shipping->set_method_id( 'flat_rate' );
		$shipping->set_method_title( 'Flat rate' );
		$order->add_item( $shipping );
		$order->save();
		$this->assertTrue( $order->needs_shipping_address() );

		$lines = $this->get_email_lines( 'WC_Email_Customer_Processing_Order', $order, $type );

		$this->assertContains( 'Hi 홍길순,', $lines );
		$this->assertContains( '홍길순', $lines );
		$this->assertContains( 'Jane Doe', $lines );
		$this->assertContains( '2 Example Street', $lines );

		// An extension can also display the recipient directly in the order details hook.
		$recipient = '';
		add_action(
			'woocommerce_email_order_details',
			function ( $current_order ) use ( &$recipient ) {
				$recipient = $current_order->get_formatted_shipping_full_name();
			}
		);
		$lines = $this->get_email_lines( 'WC_Email_New_Order', $order, $type );
		$this->assertSame( 'Jane Doe', $recipient );
		$this->assertStringContainsString( 'from 홍길순:', implode( "\n", $lines ) );
		$this->assertContains( 'Jane Doe', $lines );
		$this->assertContains( '2 Example Street', $lines );
	}

	public function test_only_billing_name_placeholders_are_formatted() {
		$order = $this->create_order( '길순', '홍' );
		$email = $this->get_email( 'WC_Email_Cancelled_Order', $order );

		$email->placeholders['{order_billing_full_name}'] = $order->get_formatted_billing_full_name();
		$email->settings['subject']                      = 'Cancelled: {order_billing_full_name} (shop: 길순 홍)';

		$this->assertSame( 'Cancelled: 홍길순 (shop: 길순 홍)', $email->get_subject() );
	}

	public function test_email_reply_to() {
		$this->assertStringContainsString( 'Reply-to: 홍길순 <buyer@example.com>', $this->get_email( 'WC_Email_New_Order', $this->create_order( '길순', '홍' ) )->get_headers() );
		$this->assertStringContainsString( 'Reply-to: Gildong Hong <buyer@example.com>', $this->get_email( 'WC_Email_New_Order', $this->create_order( 'Gildong', 'Hong' ) )->get_headers() );
	}

	public function test_shop_reply_to_is_unchanged() {
		$order  = $this->create_order( '길순', '홍' );
		$header = "Reply-to: 길순 홍 <shop@example.com>\r\n";

		$this->assertSame( $header, apply_filters( 'woocommerce_email_headers', $header, 'customer_processing_order', $order ) );
		$this->assertSame( $header, apply_filters( 'woocommerce_email_headers', $header, 'new_order', $order ) );
	}

	/**
	 * Nothing is left behind for the strings translated after an email.
	 */
	public function test_strings_are_only_filtered_in_emails() {
		$order = $this->create_order( '길순', '홍' );
		$this->get_email_lines( 'WC_Email_Customer_Processing_Order', $order, 'html' );

		$this->assertSame( 'Hi %s,', __( 'Hi %s,', 'woocommerce' ) );
		$this->assertSame( '%1$s %2$s', _x( '%1$s %2$s', 'full name', 'woocommerce' ) );
	}

	public function test_order_data_is_unchanged() {
		$order = $this->create_order( '길순', '홍' );
		$this->get_email_lines( 'WC_Email_Customer_Processing_Order', $order, 'html' );
		$order->get_formatted_billing_address();
		$order->save();

		$order = wc_get_order( $order->get_id() );
		foreach ( array( 'view', 'edit' ) as $context ) {
			$this->assertSame( '길순', $order->get_billing_first_name( $context ) );
			$this->assertSame( '홍', $order->get_billing_last_name( $context ) );
			$this->assertSame( '길순', $order->get_shipping_first_name( $context ) );
			$this->assertSame( '홍', $order->get_shipping_last_name( $context ) );
		}
	}

}
