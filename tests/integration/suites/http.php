<?php
/**
 * The plugin over real HTTP: signing in, the portal page, wp-admin, the REST
 * API's nonce check, uploads, and a customer checking out with a coupon.
 *
 * Plain PHP talking to a running site (see run.sh), not code inside
 * WordPress, because everything here is decided by the request itself:
 * cookies, nonces, redirects and multipart bodies.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

$kzsm_base     = rtrim( (string) getenv( 'KZSM_IT_URL' ), '/' );
$kzsm_passed   = 0;
$kzsm_failures = array();
$kzsm_jars     = array();

/**
 * Record a check.
 *
 * @param bool   $ok     Whether it held.
 * @param string $label  What was checked.
 * @param mixed  $detail What was seen.
 */
function check( bool $ok, string $label, $detail = null ): bool {
	global $kzsm_passed, $kzsm_failures;

	if ( $ok ) {
		++$kzsm_passed;
		return true;
	}

	$shown           = is_string( $detail ) ? $detail : json_encode( $detail );
	$kzsm_failures[] = $label . ( null === $detail ? '' : ' — saw: ' . substr( (string) $shown, 0, 400 ) );

	return false;
}

/**
 * Make a request as somebody, keeping their cookies between requests.
 *
 * @param string               $who     Whose cookies.
 * @param string               $method  Method.
 * @param string               $path    Path on the site.
 * @param array<string, mixed> $options body (array for a form, string for raw), json, headers, multipart.
 *
 * @return array{status: int, headers: array<string, string>, body: string, json: mixed, location: string}
 */
function http( string $who, string $method, string $path, array $options = array() ): array {
	global $kzsm_base, $kzsm_jars;

	if ( ! isset( $kzsm_jars[ $who ] ) ) {
		$kzsm_jars[ $who ] = (string) tempnam( sys_get_temp_dir(), 'kzsm-jar' );
	}

	$headers = $options['headers'] ?? array();
	$curl    = curl_init( 0 === strpos( $path, 'http' ) ? $path : $kzsm_base . $path );

	curl_setopt_array(
		$curl,
		array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_COOKIEJAR      => $kzsm_jars[ $who ],
			CURLOPT_COOKIEFILE     => $kzsm_jars[ $who ],
			CURLOPT_TIMEOUT        => 60,
			CURLOPT_PROXY          => '',
			CURLOPT_NOPROXY        => '*',
		)
	);

	if ( isset( $options['json'] ) ) {
		$headers[] = 'Content-Type: application/json';
		curl_setopt( $curl, CURLOPT_POSTFIELDS, json_encode( $options['json'] ) );
	} elseif ( isset( $options['multipart'] ) ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, $options['multipart'] );
	} elseif ( isset( $options['body'] ) ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, is_array( $options['body'] ) ? http_build_query( $options['body'] ) : $options['body'] );
	}

	curl_setopt( $curl, CURLOPT_HTTPHEADER, $headers );

	$raw    = (string) curl_exec( $curl );
	$size   = (int) curl_getinfo( $curl, CURLINFO_HEADER_SIZE );
	$status = (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
	$parsed = array();

	foreach ( explode( "\r\n", substr( $raw, 0, $size ) ) as $line ) {
		if ( false !== strpos( $line, ':' ) ) {
			list( $name, $value )                  = explode( ':', $line, 2 );
			$parsed[ strtolower( trim( $name ) ) ] = trim( $value );
		}
	}

	$body = substr( $raw, $size );

	return array(
		'status'   => $status,
		'headers'  => $parsed,
		'body'     => $body,
		'json'     => json_decode( $body, true ),
		'location' => $parsed['location'] ?? '',
	);
}

/**
 * Sign in through wp-login.php, as a person would.
 *
 * @param string $who      Cookie jar.
 * @param string $login    Login.
 * @param string $password Password.
 */
function sign_in( string $who, string $login, string $password ): array {
	http( $who, 'GET', '/wp-login.php' );

	return http(
		$who,
		'POST',
		'/wp-login.php',
		array(
			'body' => array(
				'log'         => $login,
				'pwd'         => $password,
				'wp-submit'   => 'Log In',
				'redirect_to' => '/manage/',
				'testcookie'  => '1',
			),
		)
	);
}

/**
 * The REST nonce the portal page hands its own script.
 *
 * @param string $html Portal page.
 */
function portal_nonce( string $html ): string {
	return preg_match( '/"nonce":"([a-f0-9]+)"/', $html, $match ) ? $match[1] : '';
}

$rest = '/wp-json/kanzoo-store-manager/v1';

// ---- Signed out ---------------------------------------------------------------

$signed_out = http( 'visitor', 'GET', '/manage/' );
check( 302 === $signed_out['status'] && false !== strpos( $signed_out['location'], 'wp-login.php' ), 'A visitor opening the portal is sent to sign in', $signed_out['status'] . ' ' . $signed_out['location'] );
check( false !== strpos( urldecode( $signed_out['location'] ), '/manage/' ), 'And comes back to the portal afterwards', $signed_out['location'] );
check( in_array( http( 'visitor', 'GET', $rest . '/session' )['status'], array( 401, 403 ), true ), 'The API refuses a visitor' );

// ---- A store manager signs in -------------------------------------------------

$login = sign_in( 'manager', 'manager', 'manager-password' );
check( 302 === $login['status'] && false !== strpos( $login['location'], '/manage/' ), 'Signing in as a store manager leads to the portal', $login['status'] . ' ' . $login['location'] );

$portal = http( 'manager', 'GET', '/manage/' );
$nonce  = portal_nonce( $portal['body'] );

check( 200 === $portal['status'], 'The portal opens for a store manager', $portal['status'] );
check( '' !== $nonce, 'The portal page carries a REST nonce for its own script' );
check( 1 === preg_match( '#kanzoo-store-manager/assets/js/app\.js\?ver=([0-9A-Za-z.-]+)#', $portal['body'], $ver ), 'The portal loads its script with the version on it' );
$installed = (string) file_get_contents( getenv( 'KZSM_IT_SITE' ) . '/wp-content/plugins/kanzoo-store-manager/kanzoo-store-manager.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
check( 1 === preg_match( '/^ \* Version:\s+(\S+)/m', $installed, $header ) && $header[1] === ( $ver[1] ?? '' ), 'The version on it is the installed plugin\'s whole version, a release candidate\'s suffix included', ( $header[1] ?? '?' ) . ' / ' . ( $ver[1] ?? '?' ) );
check( false === strpos( $portal['body'], 'id="wpadminbar"' ), 'The WordPress toolbar is not on the portal' );
check( 1 === preg_match( '/<meta name="robots" content="[^"]*noindex/i', $portal['body'] ) || false !== stripos( (string) ( $portal['headers']['x-robots-tag'] ?? '' ), 'noindex' ), 'The portal asks not to be indexed', $portal['headers']['x-robots-tag'] ?? null );

$home = http( 'manager', 'GET', '/' );
check( 200 === $home['status'], 'The storefront still opens for a store manager', $home['status'] );
check( false === strpos( $home['body'], 'plugins/kanzoo-store-manager/assets' ), 'The storefront does not load the portal\'s files' );

$shop = http( 'visitor', 'GET', '/shop/' );
check( 200 === $shop['status'] && false === strpos( $shop['body'], 'plugins/kanzoo-store-manager/assets' ), 'The shop does not load the portal\'s files for a visitor', $shop['status'] );

// Every storefront page a customer passes through, for a visitor and for a
// store manager browsing the shop: none carries the portal's files or its
// script's global.
$product_page = (string) ( http( 'visitor', 'GET', '/wp-json/wc/store/v1/products?per_page=1' )['json'][0]['permalink'] ?? '' );
$storefront   = array(
	'the home page'    => '/',
	'the shop'         => '/shop/',
	'a product page'   => (string) preg_replace( '#^https?://[^/]+#', '', $product_page ),
	'the cart'         => '/cart/',
	'the checkout'     => '/checkout/',
	'the account page' => '/my-account/',
);

check( '' !== $product_page, 'A product page is found to check', $product_page );

foreach ( array( 'visitor', 'manager' ) as $who ) {
	foreach ( $storefront as $what => $storefront_page ) {
		$shown = http( $who, 'GET', $storefront_page );

		// WooCommerce sends an empty cart's checkout back to the cart.
		if ( in_array( $shown['status'], array( 301, 302 ), true ) && 0 === strpos( $shown['location'], $kzsm_base ) ) {
			$shown = http( $who, 'GET', $shown['location'] );
		}

		check(
			200 === $shown['status'] && false === strpos( $shown['body'], 'plugins/kanzoo-store-manager/assets' ) && false === strpos( $shown['body'], 'kzsmBoot' ) && false === strpos( $shown['body'], 'kzsm-' ),
			"{$what} carries nothing of the portal's for a {$who}",
			$shown['status']
		);
	}
}

// The portal, for its part, carries nothing of the theme's or other plugins':
// it is its own document and never runs wp_head().
check( false === strpos( $portal['body'], '/wp-content/themes/' ), 'The portal loads no theme files' );
check( false === strpos( $portal['body'], 'global-styles-inline-css' ) && false === strpos( $portal['body'], 'wp-block-library' ), 'The portal carries no theme or block styles' );
check( false === strpos( $portal['body'], 'plugins/woocommerce/assets' ), "The portal loads none of WooCommerce's storefront files" );

// ---- wp-admin -----------------------------------------------------------------

$admin_pages = array(
	'/wp-admin/',
	'/wp-admin/edit.php?post_type=product',
	'/wp-admin/post-new.php?post_type=product',
	'/wp-admin/profile.php',
	'/wp-admin/admin.php?page=wc-orders',
	'/wp-admin/admin.php?page=wc-settings',
	'/wp-admin/options-general.php',
	'/wp-admin/plugins.php',
	'/wp-admin/themes.php',
	'/wp-admin/upload.php',
	'/wp-admin/users.php',
);

foreach ( $admin_pages as $admin_page ) {
	$admin_screen = http( 'manager', 'GET', $admin_page );
	check( 302 === $admin_screen['status'] && false !== strpos( $admin_screen['location'], '/manage/' ), "A store manager opening {$admin_page} is sent to the portal", $admin_screen['status'] . ' ' . $admin_screen['location'] );
}

$ajax = http(
	'manager',
	'POST',
	'/wp-admin/admin-ajax.php',
	array(
		'body' => array(
			'action' => 'heartbeat',
			'_nonce' => '',
		),
	)
);
check( 302 !== $ajax['status'], 'admin-ajax.php is not redirected, so storefront plugins keep working', $ajax['status'] );

$admin_login = sign_in( 'admin', 'admin', 'admin-password' );
check( 302 === $admin_login['status'], 'An administrator can sign in', $admin_login['status'] );
$admin_dashboard = http( 'admin', 'GET', '/wp-admin/' );
check( 200 === $admin_dashboard['status'], 'An administrator still reaches wp-admin', $admin_dashboard['status'] . ' ' . $admin_dashboard['location'] );
$settings = http( 'admin', 'GET', '/wp-admin/admin.php?page=kzsm-settings' );

// The Extra fields page runs inside wp-admin, where every field looks fine on
// its own. It has to say which approved fields the portal cannot show.
$fields_tab = http( 'admin', 'GET', '/wp-admin/admin.php?page=kzsm-settings&tab=fields' );
check( 200 === $fields_tab['status'], 'An administrator opens the Extra fields page', $fields_tab['status'] );
check( false !== strpos( $fields_tab['body'], 'loads this field only inside the WordPress admin' ), 'It flags the approved field WordPress loads only inside wp-admin' );
check( false !== strpos( $fields_tab['body'], 'only one of them can appear' ), 'It says which fields share a name' );
check( false !== strpos( $fields_tab['body'], '_trade_code' ) && false !== strpos( $fields_tab['body'], 'leaves it alone' ), 'It explains why a name the portal refuses cannot be approved' );
check( false !== strpos( $fields_tab['body'], 'Where ACF shows this group: Post Type is Product and Current User is Viewing front end.' ), 'It says where each group applies, in ACF\'s words' );
check( false !== strpos( $fields_tab['body'], 'because this rule never holds there: Post Template is Default Template.' ), 'It warns of a group that never appears in the portal, and names the rule' );

// The Diagnostics tab's field check asks the REST API with the page's nonce.
$diagnostics = http( 'admin', 'GET', '/wp-admin/admin.php?page=kzsm-settings&tab=diagnostics' );
check( 200 === $diagnostics['status'] && false !== strpos( $diagnostics['body'], 'id="kzsm-field-check"' ), 'The Diagnostics tab has the field check', $diagnostics['status'] );
preg_match( '/"fieldCheck":\{"url":"([^"]+)","nonce":"([a-f0-9]+)"/', $diagnostics['body'], $field_check );
check( isset( $field_check[2] ), 'And gives its script the address and nonce to ask with' );
$check_path  = (string) parse_url( stripslashes( $field_check[1] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- WordPress is not loaded here.
$not_product = http( 'admin', 'GET', $check_path . '999999', array( 'headers' => array( 'X-WP-Nonce: ' . ( $field_check[2] ?? '' ) ) ) );
check( 404 === $not_product['status'] && false !== strpos( $not_product['body'], 'no product or variation with that number' ), 'The check answers an administrator over HTTP, plainly for a number that is no product', $not_product['status'] );
check( 401 === http( 'admin', 'GET', $check_path . '999999' )['status'], 'Without the nonce it answers nobody' );
check( 200 === $settings['status'] && false !== strpos( $settings['body'], 'kzsm' ), 'An administrator reaches the plugin settings', $settings['status'] );

// The rest of wp-admin works for an administrator as it did without the
// plugin: every screen opens, none is sent to the portal, none shows an
// error, and none but the plugin's own settings carries its files. Orders
// are a list of posts when they are stored as posts (run.sh's HPOS=off).
$administrator_pages = array(
	'Plugins'     => '/wp-admin/plugins.php',
	'Themes'      => '/wp-admin/themes.php',
	'Settings'    => '/wp-admin/options-general.php',
	'Permalinks'  => '/wp-admin/options-permalink.php',
	'WooCommerce' => '/wp-admin/admin.php?page=wc-settings',
	'Orders'      => 'off' === getenv( 'HPOS' ) ? '/wp-admin/edit.php?post_type=shop_order' : '/wp-admin/admin.php?page=wc-orders',
	'Products'    => '/wp-admin/edit.php?post_type=product',
	'New product' => '/wp-admin/post-new.php?post_type=product',
	'Coupons'     => '/wp-admin/edit.php?post_type=shop_coupon',
	'Users'       => '/wp-admin/users.php',
	'Media'       => '/wp-admin/upload.php',
	'Profile'     => '/wp-admin/profile.php',
);

foreach ( $administrator_pages as $screen => $admin_page ) {
	$opened = http( 'admin', 'GET', $admin_page );

	check(
		200 === $opened['status'] && false === stripos( $opened['body'], 'critical error' ) && false === stripos( $opened['body'], 'Fatal error' ),
		"An administrator opens {$screen} in wp-admin",
		$opened['status'] . ' ' . $opened['location']
	);
	check( false === strpos( $opened['body'], 'kanzoo-store-manager/assets/js/app.js' ), "{$screen} in wp-admin does not load the portal's script" );
}
check( 302 === http( 'manager', 'GET', '/wp-admin/admin.php?page=kzsm-settings' )['status'], 'A store manager does not reach the plugin settings' );

// ---- The REST API needs the nonce, not just the cookie ------------------------

$with = http( 'manager', 'GET', $rest . '/session', array( 'headers' => array( 'X-WP-Nonce: ' . $nonce ) ) );
check( 200 === $with['status'], 'The API answers the portal with its nonce', $with['status'] );

$without = http( 'manager', 'GET', $rest . '/session' );
check( 401 === $without['status'], 'The API treats a cookie with no nonce as signed out', $without['status'] );

$forged = http( 'manager', 'GET', $rest . '/session', array( 'headers' => array( 'X-WP-Nonce: 0123456789' ) ) );
check( 403 === $forged['status'] && 'rest_cookie_invalid_nonce' === ( $forged['json']['code'] ?? '' ), 'A forged nonce is refused', $forged['status'] );

$csrf = http(
	'manager',
	'POST',
	$rest . '/products',
	array(
		'json' => array(
			'type' => 'simple',
			'name' => 'Made by another site',
		),
	)
);
check( in_array( $csrf['status'], array( 401, 403 ), true ), 'A write from another page, carrying only the cookie, is refused', $csrf['status'] );

// ---- Uploads ------------------------------------------------------------------

/**
 * Upload a file to the portal's media endpoint.
 *
 * @param string $name     File name.
 * @param string $contents File contents.
 * @param string $query    Query string.
 */
function upload( string $name, string $contents, string $query = '' ): array {
	global $nonce, $rest;

	$path = sys_get_temp_dir() . '/' . $name;
	file_put_contents( $path, $contents );

	$result = http(
		'manager',
		'POST',
		$rest . '/media' . $query,
		array(
			'headers'   => array( 'X-WP-Nonce: ' . $nonce ),
			'multipart' => array( 'file' => new CURLFile( $path, '', $name ) ),
		)
	);

	unlink( $path );

	return $result;
}

$jpeg = (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/photo.jpg' );

$photo = upload( 'mug-photo.jpg', $jpeg );
check( in_array( $photo['status'], array( 200, 201 ), true ) && ! empty( $photo['json']['data']['id'] ), 'A photo can be uploaded', $photo['status'] . ' ' . $photo['body'] );

$dangerous = array(
	'shell.php'      => array( '<?php echo "owned"; ?>', '' ),
	'shell.phtml'    => array( '<?php echo "owned"; ?>', '?kind=file' ),
	'shell.php5'     => array( '<?php echo "owned"; ?>', '?kind=file' ),
	'script.js'      => array( 'alert(1);', '?kind=file' ),
	'page.html'      => array( '<script>alert(1)</script>', '?kind=file' ),
	'page.htm'       => array( '<script>alert(1)</script>', '?kind=file' ),
	'run.sh'         => array( "#!/bin/sh\nrm -rf /\n", '?kind=file' ),
	'vector.svg'     => array( '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', '?kind=file' ),
	'fake-photo.jpg' => array( '<?php echo "owned"; ?>', '' ),
	'photo.php.jpg'  => array( '<?php echo "owned"; ?>', '' ),
	'.htaccess'      => array( 'AddType application/x-httpd-php .jpg', '?kind=file' ),
);

foreach ( $dangerous as $name => list( $contents, $query ) ) {
	$result = upload( $name, $contents, $query );
	check( 400 === $result['status'], "{$name} is refused", $result['status'] . ' ' . substr( $result['body'], 0, 200 ) );
}

$pdf = upload( 'spec-sheet.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", '?kind=file' );
check( in_array( $pdf['status'], array( 200, 201 ), true ), 'A PDF can be uploaded as a file', $pdf['status'] . ' ' . substr( $pdf['body'], 0, 200 ) );

$customer_upload = http( 'visitor', 'POST', $rest . '/media', array( 'multipart' => array( 'file' => new CURLFile( __FILE__, 'image/jpeg', 'x.jpg' ) ) ) );
check( in_array( $customer_upload['status'], array( 401, 403 ), true ), 'A visitor cannot upload', $customer_upload['status'] );

// ---- A customer checks out with the coupon the portal made --------------------

$cart = http( 'customer', 'GET', '/wp-json/wc/store/v1/cart' );
check( 200 === $cart['status'], 'The Store API cart opens', $cart['status'] );

$store_headers = array( 'Nonce: ' . ( $cart['headers']['nonce'] ?? '' ) );

if ( ! empty( $cart['headers']['cart-token'] ) ) {
	$store_headers[] = 'Cart-Token: ' . $cart['headers']['cart-token'];
}

$found = http( 'customer', 'GET', '/wp-json/wc/store/v1/products?search=' . rawurlencode( 'Glass Vase' ) );
$vase  = (int) ( $found['json'][0]['id'] ?? 0 );
check( $vase > 0, 'The product the coupon is for is in the shop', $found['body'] );

$napkins = (int) ( http( 'customer', 'GET', '/wp-json/wc/store/v1/products?search=' . rawurlencode( 'Paper Napkins' ) )['json'][0]['id'] ?? 0 );

$added = http(
	'customer',
	'POST',
	'/wp-json/wc/store/v1/cart/add-item',
	array(
		'headers' => $store_headers,
		'json'    => array(
			'id'       => $napkins,
			'quantity' => 1,
		),
	)
);
check( 201 === $added['status'], 'Another product can be added to the cart', $added['status'] . ' ' . substr( $added['body'], 0, 200 ) );

$wrong = http(
	'customer',
	'POST',
	'/wp-json/wc/store/v1/cart/apply-coupon',
	array(
		'headers' => $store_headers,
		'json'    => array( 'code' => 'spring10' ),
	)
);
check( 400 === $wrong['status'], 'The coupon does not apply to a cart without its product', $wrong['status'] );

http(
	'customer',
	'POST',
	'/wp-json/wc/store/v1/cart/remove-item',
	array(
		'headers' => $store_headers,
		'json'    => array( 'key' => $added['json']['items'][0]['key'] ?? '' ),
	)
);

$added = http(
	'customer',
	'POST',
	'/wp-json/wc/store/v1/cart/add-item',
	array(
		'headers' => $store_headers,
		'json'    => array(
			'id'       => $vase,
			'quantity' => 1,
		),
	)
);
check( 201 === $added['status'], 'The product can be added to the cart', $added['status'] );

$applied = http(
	'customer',
	'POST',
	'/wp-json/wc/store/v1/cart/apply-coupon',
	array(
		'headers' => $store_headers,
		'json'    => array( 'code' => 'SPRING10' ),
	)
);
check( 200 === $applied['status'], 'The coupon made in the portal applies at checkout', $applied['status'] . ' ' . substr( $applied['body'], 0, 300 ) );
check( '750' === (string) ( $applied['json']['totals']['total_discount'] ?? '' ), 'It takes 15% off the product', $applied['json']['totals'] ?? null );

$address = array(
	'first_name' => 'Grace',
	'last_name'  => 'Hopper',
	'address_1'  => '1 Compiler Lane',
	'city'       => 'London',
	'postcode'   => 'SW1A 1AA',
	'country'    => 'GB',
	'email'      => 'grace@example.test',
	'phone'      => '01234 567890',
);

$checkout = http(
	'customer',
	'POST',
	'/wp-json/wc/store/v1/checkout',
	array(
		'headers' => $store_headers,
		'json'    => array(
			'billing_address'  => $address,
			'shipping_address' => array_diff_key( $address, array( 'email' => true ) ),
			'payment_method'   => 'cod',
		),
	)
);

$order_id = (int) ( $checkout['json']['order_id'] ?? 0 );
check( 200 === $checkout['status'] && $order_id > 0, 'The customer checks out', $checkout['status'] . ' ' . substr( $checkout['body'], 0, 400 ) );

// ---- The order, as the store manager sees it ----------------------------------

$portal_order = http( 'manager', 'GET', $rest . '/orders/' . $order_id, array( 'headers' => array( 'X-WP-Nonce: ' . $nonce ) ) );
check( 200 === $portal_order['status'], 'The new order opens in the portal', $portal_order['status'] );
check( 42.5 === (float) ( $portal_order['json']['data']['total'] ?? 0 ), 'Its total has the discount taken off', $portal_order['json']['data']['total'] ?? null );
check( 7.5 === (float) ( $portal_order['json']['data']['totals']['discount'] ?? 0 ), 'Its discount is shown', $portal_order['json']['data']['totals'] ?? null );

$coupon_list = http( 'manager', 'GET', $rest . '/coupons?search=spring10', array( 'headers' => array( 'X-WP-Nonce: ' . $nonce ) ) );
$usage       = null;

foreach ( (array) ( $coupon_list['json']['data'] ?? array() ) as $row ) {
	if ( 'spring10' === strtolower( (string) ( $row['code'] ?? '' ) ) ) {
		$usage = $row['usageCount'] ?? null;
	}
}

check( 1 === (int) $usage, 'The coupon has been used once', $coupon_list['json']['data'] ?? $coupon_list['body'] );

// ---- A customer is not let into the portal ------------------------------------

$shopper = sign_in( 'shopper', 'shopper', 'shopper-password' );
check( 302 === $shopper['status'], 'A customer can sign in', $shopper['status'] );

$refused = http( 'shopper', 'GET', '/manage/' );
check( 200 !== $refused['status'] || '' === portal_nonce( $refused['body'] ), 'A customer is not given the portal', $refused['status'] );
check( false === strpos( $refused['body'], 'kanzoo-store-manager/assets/js/app.js' ), 'A customer is not sent the portal\'s script' );

// ---- Result -------------------------------------------------------------------

foreach ( $kzsm_jars as $jar ) {
	unlink( $jar );
}

// A command-line script printing plain text for run.sh, not a web page.
foreach ( $kzsm_failures as $failure ) {
	echo '  FAIL ', $failure, "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

printf( "http: %d/%d checks passed\n", $kzsm_passed, $kzsm_passed + count( $kzsm_failures ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

exit( array() === $kzsm_failures ? 0 : 1 );
