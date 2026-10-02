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

add_action(
	'wp_head',
	function () {
		?>
<script>
(function(){try{if(localStorage.getItem("abh-theme")!=="light"){document.documentElement.setAttribute("data-abh-theme","dark");}}catch(e){document.documentElement.setAttribute("data-abh-theme","dark");}})();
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
(function(){try{if(localStorage.getItem("abh-theme")!=="light"){document.documentElement.setAttribute("data-abh-theme","dark");}}catch(e){document.documentElement.setAttribute("data-abh-theme","dark");}})();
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

add_action(
	'login_footer',
	function () {
		if ( function_exists( 'abh_render_theme_toggle' ) ) {
			abh_render_theme_toggle();
		}
	}
);

function abh_render_theme_toggle() {
	echo '<button type="button" id="abh-theme-toggle" class="abh-theme-toggle" aria-pressed="true" aria-label="Switch to light mode" title="Light mode">';
	echo '<span class="abh-theme-toggle-icon abh-theme-toggle-moon" aria-hidden="true">';
	echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M21 14.3A8.5 8.5 0 0 1 9.7 3 8.6 8.6 0 1 0 21 14.3z"/></svg>';
	echo '</span>';
	echo '<span class="abh-theme-toggle-icon abh-theme-toggle-sun" aria-hidden="true">';
	echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4" fill="currentColor" stroke="none"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
	echo '</span>';
	echo '</button>';
}
