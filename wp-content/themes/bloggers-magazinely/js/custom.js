/**
 * Child override of Magazinely custom.js.
 * Keeps the Library row in the off-canvas clone (parent strips classes and our
 * prior inject could remove-without-replace).
 */
( function( $ ) {

    $( "#primary-menu li" ).has( "ul" ).addClass( "iot-dot-menu" );
    $( ".iot-dot-menu>a" ).addClass( "iot-dot-menu-a" );

    var canOpenMenu = $("body").hasClass("logged-in");
    if (canOpenMenu && !$(".iot-menu-left-open").length) {
        var $menuOpen = $('<button type="button" class="iot-menu-left-open" aria-label="Open menu"><span class="dashicons dashicons-menu"></span></button>');
        var $end = $(".abh-top-bar-end");
        if ($end.length) {
            var $nextup = $end.children(".abh-top-bar-nextup");
            if ($nextup.length) {
                $nextup.after($menuOpen);
            } else {
                $end.prepend($menuOpen);
            }
        } else {
            $("#site-navigation").append($menuOpen);
        }
    }

    if (!canOpenMenu) {
        return;
    }

    $("body").append('<aside id="iot-menu-left"><button class="iot-menu-left-close" ><span class="dashicons dashicons-menu"></span></button></aside><div class="iot-menu-left-filter"></div>');

    $clone_menu = $("#primary-menu").clone();
    $clone_menu.removeAttr("id").removeAttr("class").removeAttr("aria-expanded");
    $clone_menu.addClass( "iot-menu-left-ul" );
    $("#iot-menu-left").append($clone_menu);

    // Strip id/class only — keep data-abh-* so library/parent markers survive.
    $(".iot-menu-left-ul ul, .iot-menu-left-ul li, .iot-menu-left-ul a").each(function () {
        this.removeAttribute("id");
        this.removeAttribute("class");
    });

    // Pin the Library row to the top of the drawer immediately after clone.
    (function pinLibrary() {
        var $drawer = $("#iot-menu-left > ul.iot-menu-left-ul");
        if (!$drawer.length) return;

        var $existing = $drawer.children("li").filter(function () {
            var $a = $(this).children("a").first();
            return $a.is('[data-abh-library="1"]') || $.trim($a.text()) === "Library";
        });

        if (window.abhLibraryNav && window.abhLibraryNav.hide) {
            $existing.remove();
            return;
        }

        var href = (window.abhLibraryNav && window.abhLibraryNav.url) || "";
        var label = (window.abhLibraryNav && window.abhLibraryNav.label) || "Library";

        if ($existing.length) {
            var $keep = $existing.first();
            $existing.slice(1).remove();
            $keep.prependTo($drawer);
            $keep.children("a").first().attr("data-abh-library", "1").css({
                color: "#F4C15A",
                fontWeight: "700"
            });
            return;
        }

        if (!href) {
            var $src = $("#primary-menu a[data-abh-library='1']").first();
            if ($src.length) {
                href = $src.attr("href") || "";
                label = $.trim($src.text()) || label;
            }
        }
        if (!href) return;

        $("<li></li>")
            .append(
                $("<a></a>")
                    .attr({ href: href, "data-abh-library": "1" })
                    .text(label)
                    .css({ color: "#F4C15A", fontWeight: "700" })
            )
            .prependTo($drawer);
    })();

    $(".iot-menu-left-open").click(function(){
        $("#iot-menu-left").animate({left: '0'});
        $(".iot-menu-left-filter").animate({left: '0'});
        $("body").css({"position" : "relative"});
        $("body").animate({left: '250px'});
        $("body").css({"overflow": "hidden"});
    });

    $(".iot-menu-left-filter, .iot-menu-left-close").click(function(){
        $("#iot-menu-left").animate({left: '-250px'});
        $(".iot-menu-left-filter").animate({left: '-100%'});
        $("body").animate({left: '0'});
        setTimeout( function() {
            $("body").css({"position":"","left":"","overflow":""});
        },405);
    });

} )( jQuery );
