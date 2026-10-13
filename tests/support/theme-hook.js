const { test } = require('@playwright/test');
const { applyAbhTheme } = require('./theme');

test.beforeEach(async ({ context }) => {
	await applyAbhTheme(context);
});
