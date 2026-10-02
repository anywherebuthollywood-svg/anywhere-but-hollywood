function abhTheme() {
	const raw = String(process.env.ABH_THEME || process.env.ABH_DARK || '').toLowerCase().trim();
	if (raw === 'light' || raw === '0' || raw === 'false' || raw === 'no') {
		return 'light';
	}
	return 'dark';
}

function abhThemeOrigin() {
	const base = process.env.PLAYWRIGHT_BASE_URL || 'https://anywherebuthollywood.local';
	return new URL(base).origin;
}

function abhThemeStorageState() {
	const theme = abhTheme();
	return {
		cookies: [],
		origins: [
			{
				origin: abhThemeOrigin(),
				localStorage: [{ name: 'abh-theme', value: theme }],
			},
		],
	};
}

async function applyAbhTheme(context) {
	if (!context) {
		return;
	}
	const theme = abhTheme();
	await context.addInitScript((value) => {
		try {
			localStorage.setItem('abh-theme', value);
			if (value === 'dark') {
				document.documentElement.setAttribute('data-abh-theme', 'dark');
			} else {
				document.documentElement.setAttribute('data-abh-theme', 'light');
			}
		} catch (e) {}
	}, theme);
}

module.exports = {
	abhTheme,
	abhThemeOrigin,
	abhThemeStorageState,
	applyAbhTheme,
};
