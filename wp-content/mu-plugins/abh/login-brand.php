<?php
/**
 * Branded wp-login /pretty /login without Login Customizer.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_login_logo_url() {
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	if ( $logo_id ) {
		$url = wp_get_attachment_image_url( $logo_id, 'full' );
		if ( is_string( $url ) && $url !== '' ) {
			return $url;
		}
	}
	$icon = get_site_icon_url( 192 );
	return is_string( $icon ) ? $icon : '';
}

add_filter(
	'login_headerurl',
	function () {
		return home_url( '/' );
	}
);

add_filter(
	'login_headertext',
	function () {
		return get_bloginfo( 'name', 'display' );
	}
);

add_filter(
	'login_title',
	function () {
		return 'Sign in · ' . get_bloginfo( 'name', 'display' );
	}
);

add_filter(
	'login_body_class',
	function ( $classes ) {
		$classes[] = 'abh-login';
		return $classes;
	}
);

add_action(
	'login_enqueue_scripts',
	function () {
		$css = __DIR__ . '/login-brand.css';
		$ver = file_exists( $css ) ? (string) filemtime( $css ) : '1';
		wp_enqueue_style(
			'abh-login-brand',
			content_url( 'mu-plugins/abh/login-brand.css' ),
			array(),
			$ver
		);

		$logo = abh_login_logo_url();
		if ( $logo !== '' ) {
			$css_logo = '.login h1 a.abh-login-logo{background-image:url(' . esc_url_raw( $logo ) . ')!important;}';
			wp_add_inline_style( 'abh-login-brand', $css_logo );
		}

		wp_enqueue_style(
			'abh-login-lato',
			'https://fonts.googleapis.com/css2?family=Lato:wght@400;700&display=swap',
			array(),
			null
		);
	}
);

add_filter(
	'style_loader_tag',
	function ( $html, $handle ) {
		if ( $handle !== 'abh-login-lato' ) {
			return $html;
		}
		return str_replace( "media='all'", "media='all' crossorigin", $html );
	},
	10,
	2
);

add_filter(
	'gettext',
	function ( $translation, $text, $domain ) {
		if ( $domain !== 'default' ) {
			return $translation;
		}
		$on_login = ( isset( $GLOBALS['pagenow'] ) && $GLOBALS['pagenow'] === 'wp-login.php' )
			|| ( function_exists( 'abh_request_is_pretty_login' ) && abh_request_is_pretty_login() )
			|| ( function_exists( 'abh_request_is_wp_login_php' ) && abh_request_is_wp_login_php() );
		if ( ! $on_login ) {
			return $translation;
		}
		$map = array(
			'Log In'                    => 'Sign in',
			'Username or Email Address' => 'Email or username',
			'Remember Me'               => 'Keep me signed in',
			'Lost your password?'       => 'Forgot password?',
			'Register'                  => 'Create account',
			'&larr; Go to %s'           => '← Back to %s',
			'Get New Password'          => 'Email reset link',
		);
		return isset( $map[ $text ] ) ? $map[ $text ] : $translation;
	},
	10,
	3
);

/**
 * Logout confirm (wp_nonce_ays) only offers "log out". Add a way back.
 */
function abh_logout_confirm_back_url() {
	$back = wp_get_referer();
	if ( ! is_string( $back ) || $back === '' ) {
		$back = home_url( '/' );
	}
	$back = wp_validate_redirect( $back, home_url( '/' ) );
	return $back ? $back : home_url( '/' );
}

function abh_logout_confirm_die_handler( $message, $title = '', $args = array() ) {
	$is_logout = is_string( $title ) && str_contains( $title, 'attempting to log out' );
	if ( $is_logout && is_string( $message ) ) {
		$back     = abh_logout_confirm_back_url();
		$message .= '</p><p><a href="' . esc_url( $back ) . '">Stay signed in</a>';
	}
	_default_wp_die_handler( $message, $title, $args );
}

add_filter(
	'wp_die_handler',
	function ( $handler ) {
		$action = isset( $_REQUEST['action'] ) ? (string) wp_unslash( $_REQUEST['action'] ) : '';
		if ( $action === 'logout' ) {
			return 'abh_logout_confirm_die_handler';
		}
		return $handler;
	}
);

add_action(
	'login_footer',
	function () {
		$logo  = abh_login_logo_url();
		$brand = get_bloginfo( 'name', 'display' );
		?>
<script>
(function () {
	var login = document.getElementById("login");
	var link = login && login.querySelector("h1 a");
	if (link) {
		link.classList.add("abh-login-logo");
		<?php if ( $logo !== '' ) : ?>
		link.style.backgroundImage = "url(<?php echo esc_js( $logo ); ?>)";
		<?php endif; ?>
		if (!document.querySelector(".abh-login-brand")) {
			var brand = document.createElement("span");
			brand.className = "abh-login-brand";
			brand.textContent = <?php echo wp_json_encode( $brand ); ?>;
			link.parentNode.insertAdjacentElement("afterend", brand);
		}
	}
	var form = document.getElementById("loginform");
	if (!form) return;
	var socialWrap = form.querySelector(".abh-google-login-wrap") || document.getElementById("nsl-custom-login-form-main") || form.querySelector(".nsl-container");
	var submit = form.querySelector("p.submit");
	if (socialWrap && submit) {
		submit.insertAdjacentElement("afterend", socialWrap);
		if (!form.querySelector(".abh-login-or")) {
			var or = document.createElement("p");
			or.className = "abh-login-or";
			or.textContent = "or";
			submit.insertAdjacentElement("afterend", or);
		}
	}
})();
</script>
		<?php
	}
);
