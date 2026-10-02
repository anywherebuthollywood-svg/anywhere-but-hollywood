(function () {
	var KEY = "abh-theme";

	function isDark() {
		return document.documentElement.getAttribute("data-abh-theme") === "dark";
	}

	function syncButton() {
		var buttons = document.querySelectorAll(".abh-theme-toggle");
		if (!buttons.length) {
			return;
		}
		var dark = isDark();
		Array.prototype.forEach.call(buttons, function (btn) {
			btn.setAttribute("aria-pressed", dark ? "true" : "false");
			btn.setAttribute("aria-label", dark ? "Switch to light mode" : "Switch to dark mode");
			btn.title = dark ? "Light mode" : "Dark mode";
		});
	}

	function apply(dark) {
		if (dark) {
			document.documentElement.setAttribute("data-abh-theme", "dark");
		} else {
			document.documentElement.setAttribute("data-abh-theme", "light");
		}
		try {
			localStorage.setItem(KEY, dark ? "dark" : "light");
		} catch (e) {}
		syncButton();
	}

	document.addEventListener("click", function (e) {
		var btn = e.target.closest(".abh-theme-toggle");
		if (!btn) {
			return;
		}
		e.preventDefault();
		apply(!isDark());
	});

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", syncButton);
	} else {
		syncButton();
	}
})();
