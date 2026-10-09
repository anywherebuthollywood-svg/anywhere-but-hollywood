<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_dark_mode_asset_url( $file ) {
	return content_url( 'mu-plugins/abh/' . ltrim( $file, '/' ) );
}

function abh_dark_mode_asset_path( $file ) {
	return __DIR__ . '/' . ltrim( $file, '/' );
}

function abh_dark_mode_version( $file ) {
	$path = abh_dark_mode_asset_path( $file );
	return file_exists( $path ) ? (string) filemtime( $path ) : '1';
}

function abh_render_theme_toggle() {
}

add_action(
	'wp_head',
	function () {
		?>
<script>
(function(){document.documentElement.setAttribute("data-abh-theme","dark");try{localStorage.setItem("abh-theme","dark");}catch(e){}})();
</script>
		<?php
	},
	0
);

add_action(
	'login_head',
	function () {
		?>
<script>
(function(){document.documentElement.setAttribute("data-abh-theme","dark");try{localStorage.setItem("abh-theme","dark");}catch(e){}})();
</script>
		<?php
	},
	0
);

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style(
			'abh-dark-mode',
			abh_dark_mode_asset_url( 'dark-mode.css' ),
			array(),
			abh_dark_mode_version( 'dark-mode.css' )
		);
		wp_enqueue_script(
			'abh-dark-mode',
			abh_dark_mode_asset_url( 'dark-mode.js' ),
			array(),
			abh_dark_mode_version( 'dark-mode.js' ),
			true
		);
	},
	40
);

add_action(
	'login_enqueue_scripts',
	function () {
		wp_enqueue_style(
			'abh-dark-mode',
			abh_dark_mode_asset_url( 'dark-mode.css' ),
			array(),
			abh_dark_mode_version( 'dark-mode.css' )
		);
		wp_enqueue_script(
			'abh-dark-mode',
			abh_dark_mode_asset_url( 'dark-mode.js' ),
			array(),
			abh_dark_mode_version( 'dark-mode.js' ),
			true
		);
	},
	40
);
