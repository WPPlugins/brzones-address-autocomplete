<?php
/**
 * WooCommerce > BRZones Address: connect the account, switch lookups on or off, try a postcode, disconnect.
 *
 * @package BRZones_Address_Autocomplete
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class BRZones_AA_Admin {

	const PAGE = 'brzones-address';

	/** Hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_finish_connect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'connect', 'manual', 'disconnect', 'test', 'settings' ) as $action ) {
			add_action( 'admin_post_brzones_aa_' . $action, array( __CLASS__, 'do_' . $action ) );
		}
	}

	/**
	 * The try box script and styles, on this page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_script( 'brzones-aa-admin', plugins_url( 'assets/brzones-aa-admin.js', BRZONES_AA_FILE ), array(), BRZONES_AA_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'brzones-aa-admin',
			'brzonesAaAdmin',
			array(
				'url'    => esc_url_raw( rest_url( 'brzones-aa/v1/lookup' ) ),
				'states' => WC()->countries->get_states(),
				't'      => array(
					'looking'  => __( 'Looking up…', 'brzones-address-autocomplete' ),
					'notFound' => __( 'No place found for this postcode. Buyers type the state and city themselves.', 'brzones-address-autocomplete' ),
					'off'      => __( 'Lookups are switched off (below, or on BRZones for now).', 'brzones-address-autocomplete' ),
					'down'     => __( 'BRZones could not be reached. Checkout still works: buyers type the state and city themselves.', 'brzones-address-autocomplete' ),
					'busy'     => __( 'Too many lookups in a minute. Wait a moment and try again.', 'brzones-address-autocomplete' ),
					/* translators: %d: number of places that share the postcode */
					'places'   => __( '%d places use this postcode: buyers pick one from the city box.', 'brzones-address-autocomplete' ),
					'none'     => __( '(none in this country)', 'brzones-address-autocomplete' ),
				),
			)
		);
		wp_register_style( 'brzones-aa-admin', false, array(), BRZONES_AA_VERSION );
		wp_enqueue_style( 'brzones-aa-admin' );
		wp_add_inline_style(
			'brzones-aa-admin',
			'.brz-aa-try{max-width:760px;background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:16px 20px;margin:8px 0 16px}'
			. '.brz-aa-row{display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end}.brz-aa-col{flex:1 1 200px;margin:0 0 8px}.brz-aa-go{flex:0 0 auto}'
			. '.brz-aa-col label{display:block;font-weight:600;margin-bottom:4px}.brz-aa-col input,.brz-aa-col select{width:100%;max-width:none;min-height:36px;font-size:15px}'
			. '.brz-aa-badge{font-weight:600;font-size:11px;color:#00a32a;margin-left:6px;text-transform:uppercase}'
			. '.brz-aa-samples{margin:0 0 4px;color:#646970}.brz-aa-samples .button-link{margin-left:10px}'
			. '.brz-aa-status{min-height:1.5em;margin:4px 0 12px;font-size:14px}.brz-aa-status.ok{color:#00a32a}.brz-aa-status.warn{color:#996800}.brz-aa-status.err{color:#d63638}'
			. '.brz-aa-ms{display:inline-block;margin-left:8px;padding:1px 8px;border-radius:10px;background:#edfaef;color:#007017;font-size:12px}'
			. '.brz-aa-out input[readonly]{background:#f6f7f7}.brz-aa-json pre{background:#1d2327;color:#f0f0f1;padding:12px;border-radius:6px;overflow:auto;max-height:280px;font-size:12px}'
		);
	}

	/** Menu entry. */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'BRZones Address', 'brzones-address-autocomplete' ), __( 'BRZones Address', 'brzones-address-autocomplete' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * This page's address.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/** Stops unless the user may manage WooCommerce. */
	private static function check_cap() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'brzones-address-autocomplete' ), 403 );
		}
	}

	/**
	 * Back to the page with a message.
	 *
	 * @param string $type    success | error.
	 * @param string $message Text.
	 */
	private static function back( $type, $message ) {
		set_transient( 'brzones_aa_notice_' . get_current_user_id(), array( $type, $message ), 60 );
		wp_safe_redirect( self::url() );
		exit;
	}

	/** Connect button: off to brzones.com, which comes back with a one-time code. */
	public static function do_connect() {
		self::check_cap();
		check_admin_referer( 'brzones_aa_connect' );
		$state = wp_generate_password( 24, false );
		set_transient( 'brzones_aa_state_' . get_current_user_id(), $state, 30 * MINUTE_IN_SECONDS );
		$url = add_query_arg(
			array(
				'product' => 'address',
				'site'    => rawurlencode( home_url() ),
				'name'    => rawurlencode( get_bloginfo( 'name' ) ),
				'return'  => rawurlencode( self::url( array( 'brzones_return' => 1 ) ) ),
				'state'   => rawurlencode( $state ),
			),
			BRZones_AA_API::base() . '/woocommerce/connect'
		);
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- brzones.com, by design.
		exit;
	}

	/** Back from brzones.com: exchange the one-time code for the store key. */
	public static function maybe_finish_connect() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked with the state saved before leaving.
		if ( ! isset( $_GET['page'], $_GET['brzones_return'], $_GET['brzones_code'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$saved = get_transient( 'brzones_aa_state_' . get_current_user_id() );
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = sanitize_text_field( wp_unslash( $_GET['brzones_code'] ) );
		// phpcs:enable
		delete_transient( 'brzones_aa_state_' . get_current_user_id() );
		if ( ! $saved || ! hash_equals( (string) $saved, $state ) ) {
			self::back( 'error', __( 'The connect link did not come from this page. Press Connect again.', 'brzones-address-autocomplete' ) );
		}
		$res = BRZones_AA_API::request( 'POST', '/api/woocommerce/v1/exchange', array( 'code' => $code ), false );
		if ( is_wp_error( $res ) ) {
			self::back( 'error', $res->get_error_message() );
		}
		if ( empty( $res['keyId'] ) || empty( $res['secret'] ) ) {
			self::back( 'error', __( 'BRZones did not send a store key. Press Connect again.', 'brzones-address-autocomplete' ) );
		}
		BRZones_AA_API::save_key( $res['keyId'], $res['secret'], isset( $res['account'] ) ? $res['account'] : '' );
		/* translators: %s: account e-mail */
		self::back( 'success', sprintf( __( 'Connected to BRZones account %s. Checkout now fills in the state and city from the postcode.', 'brzones-address-autocomplete' ), isset( $res['account'] ) ? $res['account'] : '' ) );
	}

	/** A key typed in by hand (made at brzones.com/woocommerce/connect?product=address). */
	public static function do_manual() {
		self::check_cap();
		check_admin_referer( 'brzones_aa_manual' );
		$key    = isset( $_POST['key_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key_id'] ) ) ) : '';
		$secret = isset( $_POST['secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['secret'] ) ) ) : '';
		if ( '' === $key || '' === $secret ) {
			self::back( 'error', __( 'Enter both the key ID and the secret.', 'brzones-address-autocomplete' ) );
		}
		BRZones_AA_API::save_key( $key, $secret );
		$status = BRZones_AA_API::request( 'GET', '/api/woocommerce/v1/status' );
		if ( is_wp_error( $status ) ) {
			BRZones_AA_API::forget_key();
			self::back( 'error', $status->get_error_message() );
		}
		update_option( BRZones_AA_API::OPT_ACCOUNT, sanitize_text_field( isset( $status['account'] ) ? $status['account'] : '' ), false );
		/* translators: %s: account e-mail */
		self::back( 'success', sprintf( __( 'Connected to BRZones account %s. Checkout now fills in the state and city from the postcode.', 'brzones-address-autocomplete' ), isset( $status['account'] ) ? $status['account'] : '' ) );
	}

	/** Disconnect: the key stops working on brzones.com and is forgotten here. */
	public static function do_disconnect() {
		self::check_cap();
		check_admin_referer( 'brzones_aa_disconnect' );
		BRZones_AA_API::request( 'POST', '/api/woocommerce/v1/disconnect', array() );
		BRZones_AA_API::forget_key();
		self::back( 'success', __( 'Disconnected. Buyers type the state and city themselves until you connect again.', 'brzones-address-autocomplete' ) );
	}

	/** On / off and the hint under the postcode. */
	public static function do_settings() {
		self::check_cap();
		check_admin_referer( 'brzones_aa_settings' );
		update_option( BRZones_AA_Lookup::OPT_ENABLED, empty( $_POST['enabled'] ) ? 'no' : 'yes', false );
		update_option( BRZones_AA_Lookup::OPT_HINT, empty( $_POST['hint'] ) ? 'no' : 'yes', false );
		update_option( BRZones_AA_Lookup::OPT_ORDER, empty( $_POST['postcode_first'] ) ? 'no' : 'yes', false );
		delete_transient( 'brzones_aa_down' );
		self::back( 'success', __( 'Saved.', 'brzones-address-autocomplete' ) );
	}

	/** Try a postcode. */
	public static function do_test() {
		self::check_cap();
		check_admin_referer( 'brzones_aa_test' );
		$country  = isset( $_POST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ) ) ) : '';
		$postcode = isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : '';
		$result   = BRZones_AA_Lookup::lookup( $country, $postcode, false );
		set_transient(
			'brzones_aa_test_' . get_current_user_id(),
			array(
				'country'  => $country,
				'postcode' => $postcode,
				'result'   => $result,
			),
			300
		);
		wp_safe_redirect( self::url() . '#brzones-test' );
		exit;
	}

	/** The page. */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$uid    = get_current_user_id();
		$notice = get_transient( 'brzones_aa_notice_' . $uid );
		delete_transient( 'brzones_aa_notice_' . $uid );
		$test = get_transient( 'brzones_aa_test_' . $uid );
		delete_transient( 'brzones_aa_test_' . $uid );
		$connected = BRZones_AA_API::connected();
		$status    = $connected ? BRZones_AA_API::request( 'GET', '/api/woocommerce/v1/status' ) : null;
		$base      = BRZones_AA_API::base();
		$enabled   = 'yes' === get_option( BRZones_AA_Lookup::OPT_ENABLED, 'yes' );
		$hint      = 'yes' === get_option( BRZones_AA_Lookup::OPT_HINT, 'yes' );
		$first     = 'yes' === get_option( BRZones_AA_Lookup::OPT_ORDER, 'yes' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'BRZones Address Autocomplete', 'brzones-address-autocomplete' ); ?></h1>
			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice[0] ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'When a buyer types a postcode at checkout, the state and city are filled in. If several places share the postcode, the city box lists them. Works on the Checkout block, the classic checkout and My account addresses. Free: lookups do not count toward any BRZones plan.', 'brzones-address-autocomplete' ); ?></p>

			<h2><?php esc_html_e( 'BRZones account', 'brzones-address-autocomplete' ); ?></h2>
			<?php if ( ! $connected ) : ?>
				<p><?php esc_html_e( 'Connect this store to a BRZones account (a free account is enough).', 'brzones-address-autocomplete' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="brzones_aa_connect">
					<?php wp_nonce_field( 'brzones_aa_connect' ); ?>
					<?php submit_button( __( 'Connect BRZones account', 'brzones-address-autocomplete' ), 'primary', 'submit', false ); ?>
				</form>
				<details style="margin-top:16px">
					<summary><?php esc_html_e( 'Enter a key by hand', 'brzones-address-autocomplete' ); ?></summary>
					<p>
						<?php
						printf(
							/* translators: %s: link to brzones.com */
							esc_html__( 'Make a store key at %s, then paste it here.', 'brzones-address-autocomplete' ),
							'<a href="' . esc_url( $base . '/woocommerce/connect?product=address' ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '#^https?://#', '', $base ) . '/woocommerce/connect' ) . '</a>'
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="brzones_aa_manual">
						<?php wp_nonce_field( 'brzones_aa_manual' ); ?>
						<table class="form-table" role="presentation">
							<tr><th scope="row"><label for="brz-key"><?php esc_html_e( 'Key ID', 'brzones-address-autocomplete' ); ?></label></th><td><input class="regular-text" id="brz-key" name="key_id" autocomplete="off"></td></tr>
							<tr><th scope="row"><label for="brz-secret"><?php esc_html_e( 'Secret', 'brzones-address-autocomplete' ); ?></label></th><td><input class="regular-text" id="brz-secret" name="secret" type="password" autocomplete="off"></td></tr>
						</table>
						<?php submit_button( __( 'Save key', 'brzones-address-autocomplete' ), 'secondary', 'submit', false ); ?>
					</form>
				</details>
			<?php else : ?>
				<?php if ( is_wp_error( $status ) ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( $status->get_error_message() ); ?></p></div>
				<?php else : ?>
					<p>
						<?php
						/* translators: %s: account e-mail */
						echo esc_html( sprintf( __( 'Connected to BRZones account %s.', 'brzones-address-autocomplete' ), isset( $status['account'] ) ? $status['account'] : '' ) );
						?>
					</p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect this store from BRZones?', 'brzones-address-autocomplete' ) ); ?>');">
					<input type="hidden" name="action" value="brzones_aa_disconnect">
					<?php wp_nonce_field( 'brzones_aa_disconnect' ); ?>
					<?php submit_button( __( 'Disconnect', 'brzones-address-autocomplete' ), 'delete', 'submit', false ); ?>
				</form>

				<h2 id="brzones-test"><?php esc_html_e( 'Try it: what buyers see at checkout', 'brzones-address-autocomplete' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Pick a country and type a postcode. The state and city fill in as you type, the same way they do on your checkout.', 'brzones-address-autocomplete' ); ?></p>
				<?php $try_country = is_array( $test ) ? $test['country'] : WC()->countries->get_base_country(); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="brz-aa-try" id="brz-aa-try">
					<input type="hidden" name="action" value="brzones_aa_test">
					<?php wp_nonce_field( 'brzones_aa_test' ); ?>
					<div class="brz-aa-row">
						<p class="brz-aa-col">
							<label for="brz-aa-country"><?php esc_html_e( 'Country / Region', 'brzones-address-autocomplete' ); ?></label>
							<select id="brz-aa-country" name="country">
								<?php foreach ( WC()->countries->get_countries() as $code => $name ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $code, $try_country ); ?>><?php echo esc_html( html_entity_decode( $name ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p class="brz-aa-col">
							<label for="brz-aa-postcode"><?php esc_html_e( 'Postcode', 'brzones-address-autocomplete' ); ?></label>
							<input id="brz-aa-postcode" name="postcode" value="<?php echo esc_attr( is_array( $test ) ? $test['postcode'] : '' ); ?>" autocomplete="off" spellcheck="false">
						</p>
						<p class="brz-aa-col brz-aa-go">
							<?php submit_button( __( 'Look up', 'brzones-address-autocomplete' ), 'primary', 'submit', false ); ?>
						</p>
					</div>
					<p class="brz-aa-samples"><?php esc_html_e( 'Examples:', 'brzones-address-autocomplete' ); ?>
						<?php foreach ( array( 'AU' => '2000', 'US' => '90001', 'GB' => 'SW1A 1AA', 'CA' => 'M5V 3L9', 'DE' => '10115' ) as $cc => $pc ) : ?>
							<button type="button" class="button-link" data-country="<?php echo esc_attr( $cc ); ?>" data-postcode="<?php echo esc_attr( $pc ); ?>"><?php echo esc_html( $cc . ' ' . $pc ); ?></button>
						<?php endforeach; ?>
					</p>
					<p class="brz-aa-status" id="brz-aa-status" aria-live="polite"></p>
					<div class="brz-aa-row brz-aa-out" id="brz-aa-out" hidden>
						<p class="brz-aa-col">
							<label for="brz-aa-state"><?php esc_html_e( 'State / Province', 'brzones-address-autocomplete' ); ?> <span class="brz-aa-badge"><?php esc_html_e( 'filled in', 'brzones-address-autocomplete' ); ?></span></label>
							<input id="brz-aa-state" readonly>
						</p>
						<p class="brz-aa-col">
							<label for="brz-aa-city"><?php esc_html_e( 'City', 'brzones-address-autocomplete' ); ?> <span class="brz-aa-badge"><?php esc_html_e( 'filled in', 'brzones-address-autocomplete' ); ?></span></label>
							<select id="brz-aa-city"></select>
						</p>
					</div>
					<details class="brz-aa-json" id="brz-aa-json" hidden>
						<summary><?php esc_html_e( 'Response', 'brzones-address-autocomplete' ); ?></summary>
						<pre id="brz-aa-json-body"></pre>
					</details>
				</form>
				<?php if ( is_array( $test ) ) : ?>
					<?php $r = $test['result']; ?>
					<div id="brzones-test-result">
					<?php if ( ! empty( $r['ok'] ) ) : ?>
						<table class="widefat striped" style="max-width:720px"><tbody>
							<tr><th><?php esc_html_e( 'State', 'brzones-address-autocomplete' ); ?></th><td><?php echo esc_html( trim( $r['stateName'] . ( '' !== $r['state'] ? ' (' . $r['state'] . ')' : '' ) ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'City', 'brzones-address-autocomplete' ); ?></th><td><?php echo esc_html( $r['city'] ); ?></td></tr>
							<?php if ( count( $r['cities'] ) > 1 ) : ?>
								<tr><th><?php esc_html_e( 'Places with this postcode', 'brzones-address-autocomplete' ); ?></th><td><?php echo esc_html( implode( ', ', $r['cities'] ) ); ?></td></tr>
							<?php endif; ?>
						</tbody></table>
					<?php elseif ( isset( $r['code'] ) && 'not_found' === $r['code'] ) : ?>
						<div class="notice notice-warning inline"><p><?php esc_html_e( 'No place found for this postcode. Buyers type the state and city themselves.', 'brzones-address-autocomplete' ); ?></p></div>
					<?php elseif ( isset( $r['code'] ) && 'off' === $r['code'] ) : ?>
						<div class="notice notice-warning inline"><p><?php esc_html_e( 'Lookups are switched off (below, or on BRZones for now).', 'brzones-address-autocomplete' ); ?></p></div>
					<?php elseif ( isset( $r['code'] ) && 'input' === $r['code'] ) : ?>
						<div class="notice notice-warning inline"><p><?php esc_html_e( 'Enter a two-letter country code and a postcode.', 'brzones-address-autocomplete' ); ?></p></div>
					<?php else : ?>
						<div class="notice notice-error inline"><p><?php esc_html_e( 'BRZones could not be reached. Checkout still works: buyers type the state and city themselves.', 'brzones-address-autocomplete' ); ?></p></div>
					<?php endif; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Settings', 'brzones-address-autocomplete' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="brzones_aa_settings">
				<?php wp_nonce_field( 'brzones_aa_settings' ); ?>
				<p><label><input type="checkbox" name="enabled" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'Fill in the state and city from the postcode', 'brzones-address-autocomplete' ); ?></label></p>
				<p><label><input type="checkbox" name="hint" value="1" <?php checked( $hint ); ?>> <?php esc_html_e( 'Show a short note under the postcode after filling in', 'brzones-address-autocomplete' ); ?></label></p>
				<p><label><input type="checkbox" name="postcode_first" value="1" <?php checked( $first ); ?>> <?php esc_html_e( 'Move the postcode before the city and state, so they are filled in before the buyer gets to them', 'brzones-address-autocomplete' ); ?></label></p>
				<?php submit_button( __( 'Save', 'brzones-address-autocomplete' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
