/**
 * ShadowKrypt - Native admin download buttons
 */
(function($) {
    'use strict';

    function getThemesBySlug() {
        var map = {};
        var settings = window._wpThemeSettings || {};
        var themes = settings.themes || [];

        themes.forEach(function(theme) {
            if (theme.id && theme.actions && theme.actions.download) {
                map[theme.id] = theme;
            }
        });

        return map;
    }

    function decodeHtml(value) {
        return $('<textarea />').html(value || '').text();
    }

    function addThemeDownloadButtons() {
        var themes = getThemesBySlug();

        $('.theme[data-slug]').each(function() {
            var card = $(this);
            var slug = card.data('slug');
            var theme = themes[slug];
            var actions = card.find('.theme-actions').first();

            if (!theme || !actions.length || actions.find('.scwp-download-theme').length) {
                return;
            }

            actions.addClass('scwp-has-download');

            $('<a />', {
                class: 'button scwp-download-theme',
                href: theme.actions.download,
                text: 'Download',
                'aria-label': 'Download ' + decodeHtml(theme.name || slug)
            }).appendTo(actions);
        });
    }

    $(function() {
        addThemeDownloadButtons();
        setTimeout(addThemeDownloadButtons, 250);
        setTimeout(addThemeDownloadButtons, 800);

        var browser = document.querySelector('.theme-browser');
        if (browser && window.MutationObserver) {
            new MutationObserver(addThemeDownloadButtons).observe(browser, {
                childList: true,
                subtree: true
            });
        }
    });
})(jQuery);
