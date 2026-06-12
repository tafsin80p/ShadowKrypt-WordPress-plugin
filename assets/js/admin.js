/**
 * ShadowKrypt - Admin JavaScript
 */
(function($) {
    'use strict';

    function activateTab(tab, $clickedTab) {
        var $wrap = $clickedTab && $clickedTab.length ? $clickedTab.closest('.scwp-wrap') : $('.scwp-wrap').first();
        if (!$wrap.length) {
            return;
        }

        var $targetTab = $wrap.find('.scwp-tab[data-tab="' + tab + '"]');
        var $nextPanel = $wrap.find('#panel-' + tab);
        if (!$targetTab.length || !$nextPanel.length || $targetTab.hasClass('active')) {
            return;
        }

        $wrap.find('.scwp-tab').removeClass('active');
        $targetTab.addClass('active');

        var $panels = $wrap.find('.scwp-tab-panels > .scwp-panel');
        var $currentPanel = $panels.filter('.active');

        $panels.removeClass('is-entering is-leaving');
        $nextPanel.addClass('active is-entering');

        if ($currentPanel.length) {
            $currentPanel.addClass('is-leaving');
        }

        window.setTimeout(function() {
            $currentPanel.removeClass('active is-leaving');
            $nextPanel.removeClass('is-entering');
        }, 340);
    }

    // Button spinner helpers
    function showButtonSpinner(btn) {
        btn.addClass('saving');
        if (!btn.find('.scwp-btn-spinner').length) {
            btn.prepend('<span class="scwp-btn-spinner" aria-hidden="true"></span>');
        }
        btn.find('svg').hide();
    }

    function hideButtonSpinner(btn) {
        btn.removeClass('saving');
        btn.find('.scwp-btn-spinner').remove();
        btn.find('svg').show();
    }

    // Tab switching
    $(document).on('click', '.scwp-tab', function() {
        activateTab($(this).data('tab'), $(this));
    });

    if (window.location.hash && window.location.hash.indexOf('#panel-') === 0) {
        activateTab(window.location.hash.replace('#panel-', ''));
    }

    // Toggle label update
    $(document).on('change', '.scwp-toggle input', function() {
        var label = $(this).siblings('.scwp-toggle-label');
        var card = $(this).closest('.scwp-card, .scwp-settings-card');
        var onLabel = label.data('on-label') || 'Hidden';
        var offLabel = label.data('off-label') || 'Visible';
        var activeClass = label.data('active-class') || 'hidden-item';
        var badgeClass = label.data('badge-class') || 'stealth';
        var badgeText = label.data('badge-text') || onLabel;

        if ($(this).is(':checked')) {
            label.text(onLabel);
            card.addClass(activeClass);
            var status = card.find('.scwp-card-status');
            if (status.length && !status.find('.' + badgeClass).length) {
                status.append('<span class="scwp-badge ' + badgeClass + '">' + badgeText + '</span>');
            }
        } else {
            label.text(offLabel);
            card.removeClass(activeClass);
            card.find('.scwp-badge.' + badgeClass).remove();
        }
    });

    // Speed page tabs (futuristic UI)
    $(document).on('click', '.scwp-speed-tab', function() {
        var tab = $(this).data('speed-tab');
        if (!tab) return;

        $('.scwp-speed-tab').removeClass('active');
        $(this).addClass('active');

        var $panel = 'system' === tab
            ? $('#scwp-speed-panel-system')
            : $('#scwp-speed-panel-' + tab);

        $('.scwp-speed-panel').removeClass('active');
        if ($panel.length) {
            void $panel[0].offsetWidth;
            $panel.addClass('active');
        }
    });

    var speedSaveTimer = null;
    var speedBulkUpdating = false;
    var hideSaveTimer = null;
    var securitySaveTimer = null;
    var updateSaveTimer = null;
    var updateBulkUpdating = false;
    var AUTO_SAVE_DELAY = 450;

    $(document).on('change', '.scwp-speed-feature .scwp-toggle input', function() {
        var $feature = $(this).closest('.scwp-speed-feature');
        $feature.addClass('scwp-speed-toggle-flash');
        setTimeout(function() {
            $feature.removeClass('scwp-speed-toggle-flash');
        }, 550);

        if (!speedBulkUpdating) {
            autoSaveSpeedSettings();
        }
    });

    $(document).on('change input', '#scwp-speed-revision-limit', function() {
        if (!speedBulkUpdating) {
            autoSaveSpeedSettings();
        }
    });

    var SPEED_RING_CIRCUMFERENCE = 263.89;

    function getSpeedRingCircumference($fill) {
        if ($fill && $fill.length && typeof $fill[0].getTotalLength === 'function') {
            return $fill[0].getTotalLength();
        }
        return SPEED_RING_CIRCUMFERENCE;
    }

    function parseSpeedPercent(value) {
        if (typeof value === 'number' && !isNaN(value)) {
            return value;
        }
        if (!value || value === '—') {
            return 0;
        }
        return parseInt(String(value).replace('%', ''), 10) || 0;
    }

    function animateSpeedRing($gauge, percent) {
        if (!$gauge || !$gauge.length) {
            return;
        }

        percent = Math.max(0, Math.min(100, percent));
        var $fill = $gauge.find('.scwp-speed-ring-fill');
        var circumference = getSpeedRingCircumference($fill);
        var offset = circumference - (percent / 100) * circumference;

        $fill.css({
            strokeDasharray: circumference + ' ' + circumference,
            strokeDashoffset: offset
        });
        $gauge.attr('data-score', percent);
        $gauge.removeClass('is-low is-mid is-high');
        if (percent >= 90) {
            $gauge.addClass('is-high');
        } else if (percent >= 50) {
            $gauge.addClass('is-mid');
        } else if (percent > 0) {
            $gauge.addClass('is-low');
        }
        $gauge.addClass('scwp-speed-ring-animate');
        setTimeout(function() {
            $gauge.removeClass('scwp-speed-ring-animate');
        }, 900);
    }

    function animateSpeedCount($el, end, suffix) {
        if (!$el || !$el.length) {
            return;
        }

        suffix = suffix || '';
        var raw = $el.text().replace(suffix, '');
        var start = parseInt(raw, 10);
        if (isNaN(start)) {
            $el.text(end + suffix);
            return;
        }

        end = parseInt(end, 10);
        if (isNaN(end) || start === end) {
            $el.text(end + suffix);
            return;
        }

        var duration = 650;
        var startTime = null;

        function step(timestamp) {
            if (!startTime) {
                startTime = timestamp;
            }
            var progress = Math.min((timestamp - startTime) / duration, 1);
            var current = Math.round(start + (end - start) * progress);
            $el.text(current + suffix);
            if (progress < 1) {
                requestAnimationFrame(step);
            }
        }

        requestAnimationFrame(step);
    }

    function updateSpeedStatusPill(stats) {
        var $pill = $('#scwp-speed-status-pill');
        if (!$pill.length || !stats) {
            return;
        }

        var hasPsi = !!stats.has_psi;
        var score = typeof stats.score === 'number' && !isNaN(stats.score) ? stats.score : parseSpeedPercent(stats.score_label);
        var label = stats.status_label || (hasPsi && score >= 90 ? 'Ultra Fast' : (hasPsi && score >= 60 ? 'Optimised' : 'Run PageSpeed Audit'));

        $pill.removeClass('is-ultra is-default');
        if (hasPsi && score >= 90) {
            $pill.addClass('is-ultra');
        } else if (!hasPsi || score < 60) {
            $pill.addClass('is-default');
        }

        var $dot = $pill.find('.scwp-speed-status-dot').detach();
        $pill.empty().append($dot).append(document.createTextNode(' ' + label));
    }

    function triggerSpeedBoost() {
        var $shell = $('.scwp-speed-shell');
        if (!$shell.length) {
            return;
        }
        $shell.addClass('scwp-speed-boost');
        setTimeout(function() {
            $shell.removeClass('scwp-speed-boost');
        }, 1000);
    }

    function initSpeedPage() {
        var $shell = $('.scwp-speed-shell');
        if (!$shell.length) {
            return;
        }

        requestAnimationFrame(function() {
            $shell.addClass('scwp-speed-loaded');
            animateSpeedRing($('#scwp-speed-gauge-performance'), parseSpeedPercent($('#scwp-speed-gauge-performance').data('score')));
            animateSpeedRing($('#scwp-speed-gauge-cwv'), parseSpeedPercent($('#scwp-speed-gauge-cwv').data('score')));
        });
    }

    function hasSeenSpeedPreloader() {
        return !!(typeof scwpData !== 'undefined' && scwpData.speedPreloaderSeen);
    }

    function markSpeedPreloaderSeen() {
        if (typeof scwpData === 'undefined') {
            return;
        }

        scwpData.speedPreloaderSeen = true;

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_speed_preloader_seen',
                nonce: scwpData.nonce
            }
        });
    }

    function skipSpeedPreloader($shell, $preloader, $main) {
        $('body').removeClass('scwp-speed-loading');
        $shell.removeClass('scwp-speed-shell--loading').addClass('scwp-speed-loaded');
        if ($preloader.length) {
            $preloader.remove();
        }
        $main.attr('aria-hidden', 'false').addClass('is-visible');
        initSpeedPage();
    }

    function initSpeedPreloader() {
        var $shell = $('.scwp-speed-shell');
        var $preloader = $('#scwp-speed-preloader');
        var $main = $('#scwp-speed-main');
        var $ignite = $('#scwp-speed-ignite');
        var $status = $('#scwp-speed-preloader-status');
        var launched = false;

        if (!$shell.length || !$main.length) {
            return;
        }

        if (hasSeenSpeedPreloader() || !$preloader.length || !$ignite.length) {
            skipSpeedPreloader($shell, $preloader, $main);
            return;
        }

        $('body').addClass('scwp-speed-loading');

        function revealSpeedMain() {
            markSpeedPreloaderSeen();
            $('body').removeClass('scwp-speed-loading');
            $preloader.addClass('is-done');
            $shell.removeClass('scwp-speed-shell--loading');
            $main.attr('aria-hidden', 'false');

            setTimeout(function() {
                $preloader.remove();
                $main.addClass('is-visible');
                initSpeedPage();
            }, 550);
        }

        function launchSequence() {
            if (launched) {
                return;
            }
            launched = true;
            $ignite.prop('disabled', true);
            $status.text('Igniting engines...');
            $preloader.addClass('is-arming');

            setTimeout(function() {
                $status.text('Launching...');
                $preloader.removeClass('is-arming').addClass('is-launching');
            }, 450);

            var launchDelay = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 500 : 1300;
            setTimeout(revealSpeedMain, launchDelay);
        }

        $ignite.on('change', function() {
            if ($(this).is(':checked')) {
                launchSequence();
            }
        });
    }

    // Self-hide toggle label
    $(document).on('change', '#scwp-hide-self', function() {
        var label = $(this).siblings('.scwp-toggle-label');
        label.text($(this).is(':checked') ? 'Hidden' : 'Visible');
    });

    // Search plugins
    $(document).on('input', '#scwp-search-plugins', function() {
        var query = $(this).val().toLowerCase();
        $('#scwp-plugins-grid .scwp-card').each(function() {
            var name = $(this).data('name');
            $(this).toggle(name.indexOf(query) > -1);
        });
    });

    // Search themes
    $(document).on('input', '#scwp-search-themes', function() {
        var query = $(this).val().toLowerCase();
        $('#scwp-themes-grid .scwp-card').each(function() {
            var name = $(this).data('name');
            $(this).toggle(name.indexOf(query) > -1);
        });
    });

    function saveHideSettings() {
        if (!$('#scwp-hide-self').length) {
            return;
        }

        var hiddenPlugins = [];
        var hiddenThemes = [];

        $('input[name="hidden_plugins[]"]:checked').each(function() {
            hiddenPlugins.push($(this).val());
        });
        $('input[name="hidden_themes[]"]:checked').each(function() {
            hiddenThemes.push($(this).val());
        });

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_save_settings',
                nonce: scwpData.nonce,
                hidden_plugins: hiddenPlugins,
                hidden_themes: hiddenThemes,
                hide_self: $('#scwp-hide-self').is(':checked') ? 1 : 0,
                cleanup_on_deactivation: $('#scwp-cleanup-on-deactivation').is(':checked') ? 1 : 0
            },
            success: function(response) {
                if (response.success) {
                    showToast(response.data.message, 'success');
                } else {
                    showToast('Error saving settings', 'error');
                }
            },
            error: function() {
                showToast('Network error. Please try again.', 'error');
            }
        });
    }

    function autoSaveHideSettings() {
        clearTimeout(hideSaveTimer);
        hideSaveTimer = setTimeout(saveHideSettings, AUTO_SAVE_DELAY);
    }

    function saveSecuritySettings() {
        if (!$('#scwp-file-monitor-enabled').length) {
            return;
        }

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_save_security_settings',
                nonce: scwpData.nonce,
                file_monitor: $('#scwp-file-monitor-enabled').is(':checked') ? 1 : 0,
                admin_alerts: $('#scwp-admin-alerts-enabled').is(':checked') ? 1 : 0,
                login_limiter: $('#scwp-login-limiter-enabled').is(':checked') ? 1 : 0,
                max_attempts: $('#scwp-login-max-attempts').val(),
                lockout_minutes: $('#scwp-login-lockout-minutes').val(),
                admin_path_slug: $('#scwp-admin-access-slug').val(),
                admin_path_enabled: $('#scwp-admin-path-enabled').is(':checked') ? 1 : 0
            },
            success: function(response) {
                if (response.success) {
                    showToast(response.data.message, 'success');
                } else {
                    showToast('Error saving security settings', 'error');
                }
            },
            error: function() {
                showToast('Network error. Please try again.', 'error');
            }
        });
    }

    function autoSaveSecuritySettings() {
        clearTimeout(securitySaveTimer);
        securitySaveTimer = setTimeout(saveSecuritySettings, AUTO_SAVE_DELAY);
    }

    function saveUpdateSettings() {
        if (!$('input[name="block_all_plugin_updates"]').length) {
            return;
        }

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_save_update_settings',
                nonce: scwpData.nonce,
                block_all_plugin_updates: $('input[name="block_all_plugin_updates"]').prop('checked') ? 1 : 0,
                block_all_theme_updates: $('input[name="block_all_theme_updates"]').prop('checked') ? 1 : 0,
                blocked_plugin_updates: $('input[name="blocked_plugin_updates[]"]:checked').map(function() {
                    return $(this).val();
                }).get(),
                blocked_theme_updates: $('input[name="blocked_theme_updates[]"]:checked').map(function() {
                    return $(this).val();
                }).get()
            },
            success: function(response) {
                if (response.success) {
                    showToast(response.data.message, 'success');
                } else {
                    showToast(response.data || 'Error saving settings', 'error');
                }
            },
            error: function() {
                showToast('Network error. Please try again.', 'error');
            }
        });
    }

    function autoSaveUpdateSettings() {
        if (updateBulkUpdating) {
            return;
        }
        clearTimeout(updateSaveTimer);
        updateSaveTimer = setTimeout(saveUpdateSettings, AUTO_SAVE_DELAY);
    }

    function syncUpdateBlockAll(scope, blockAll) {
        var selector = 'plugins' === scope
            ? '#scwp-plugins-grid input[name="blocked_plugin_updates[]"]'
            : '#scwp-themes-grid input[name="blocked_theme_updates[]"]';

        updateBulkUpdating = true;
        $(selector).each(function() {
            var $input = $(this);
            if ($input.prop('checked') === blockAll) {
                return;
            }
            $input.prop('checked', blockAll).trigger('change');
        });
        updateBulkUpdating = false;
    }

    function setUpdateBlockAllMaster(scope, enabled) {
        var name = 'plugins' === scope ? 'block_all_plugin_updates' : 'block_all_theme_updates';
        var $master = $('input[name="' + name + '"]');
        var $label = $master.siblings('.scwp-toggle-label');

        updateBulkUpdating = true;
        $master.prop('checked', enabled);
        $label.text(enabled ? ($label.data('on-label') || 'All Blocked') : ($label.data('off-label') || 'Block All'));
        $('.scwp-update-section--master[data-scope="' + scope + '"]').toggleClass('is-active', enabled);
        updateBulkUpdating = false;
    }

    $(document).on('change', 'input[name="hidden_plugins[]"], input[name="hidden_themes[]"], #scwp-hide-self, #scwp-cleanup-on-deactivation', function() {
        autoSaveHideSettings();
    });

    $(document).on('change', '#scwp-file-monitor-enabled, #scwp-admin-alerts-enabled, #scwp-login-limiter-enabled, #scwp-admin-path-enabled', function() {
        autoSaveSecuritySettings();
    });

    $(document).on('change input', '#scwp-login-max-attempts, #scwp-login-lockout-minutes, #scwp-admin-access-slug', function() {
        autoSaveSecuritySettings();
    });

    $(document).on('change', 'input[name="block_all_plugin_updates"]', function() {
        if (updateBulkUpdating) {
            return;
        }
        var blockAll = $(this).is(':checked');
        $('.scwp-update-section--master[data-scope="plugins"]').toggleClass('is-active', blockAll);
        syncUpdateBlockAll('plugins', blockAll);
        autoSaveUpdateSettings();
    });

    $(document).on('change', 'input[name="block_all_theme_updates"]', function() {
        if (updateBulkUpdating) {
            return;
        }
        var blockAll = $(this).is(':checked');
        $('.scwp-update-section--master[data-scope="themes"]').toggleClass('is-active', blockAll);
        syncUpdateBlockAll('themes', blockAll);
        autoSaveUpdateSettings();
    });

    $(document).on('change', 'input[name="blocked_plugin_updates[]"]', function() {
        if (updateBulkUpdating) {
            return;
        }
        if (!$(this).is(':checked') && $('input[name="block_all_plugin_updates"]').is(':checked')) {
            setUpdateBlockAllMaster('plugins', false);
        }
        autoSaveUpdateSettings();
    });

    $(document).on('change', 'input[name="blocked_theme_updates[]"]', function() {
        if (updateBulkUpdating) {
            return;
        }
        if (!$(this).is(':checked') && $('input[name="block_all_theme_updates"]').is(':checked')) {
            setUpdateBlockAllMaster('themes', false);
        }
        autoSaveUpdateSettings();
    });

    // Toggle visibility/enable of custom admin slug input
    $(document).on('change', '#scwp-admin-path-enabled', function() {
        var on = $(this).is(':checked');
        var label = $('#scwp-admin-access-slug').closest('label');
        if (on) {
            label.find('input').prop('disabled', false);
            label.show();
        } else {
            label.find('input').prop('disabled', true);
            label.hide();
        }
    });

    // Initialize admin-path input visibility on load
    $(document).ready(function() {
        var enabled = $('#scwp-admin-path-enabled').is(':checked');
        var label = $('#scwp-admin-access-slug').closest('label');
        if (!enabled) label.hide();
        else label.show();
    });

    // Run file security scan
    $(document).on('click', '#scwp-scan-files', function(e) {
        e.preventDefault();
        var btn = $(this);
        btn.addClass('saving').text('Scanning...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_security_scan_files',
                nonce: scwpData.nonce
            },
            success: function(response) {
                btn.removeClass('saving').text('Scan Files');
                if (response.success) {
                    $('#scwp-security-scan-results').html(response.data.html);
                    showToast(response.data.message, 'success');
                } else {
                    showToast('Error scanning files', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text('Scan Files');
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    // Reset file security baseline
    $(document).on('click', '#scwp-reset-baseline', function(e) {
        e.preventDefault();
        var btn = $(this);
        btn.addClass('saving').text('Resetting...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_security_reset_baseline',
                nonce: scwpData.nonce
            },
            success: function(response) {
                btn.removeClass('saving').text('Reset Baseline');
                if (response.success) {
                    $('#scwp-security-scan-results').html(response.data.html);
                    showToast(response.data.message, 'success');
                } else {
                    showToast('Error resetting baseline', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text('Reset Baseline');
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    // Send SMTP test email
    $(document).on('click', '#scwp-send-smtp-test', function(e) {
        e.preventDefault();
        var btn = $(this);
        var originalText = btn.text();
        btn.addClass('saving').text('Sending...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_smtp_send_test',
                nonce: scwpData.nonce,
                recipient: $('#scwp-smtp-test-recipient').val(),
                subject: $('#scwp-smtp-test-subject').val(),
                message: $('#scwp-smtp-test-message').val()
            },
            success: function(response) {
                var data = response.data || {};
                btn.removeClass('saving').text(originalText);

                if (data.html) {
                    $('#scwp-smtp-test-result').html(data.html);
                }

                if (data.logs_html) {
                    $('#scwp-smtp-failed-log').html(data.logs_html);
                }

                if (response.success) {
                    showToast(data.message || 'Test email sent successfully.', 'success');
                } else {
                    showToast(data.message || 'Test email failed.', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text(originalText);
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    // Clear SMTP failed email log
    $(document).on('click', '#scwp-clear-smtp-log', function(e) {
        e.preventDefault();
        var btn = $(this);
        var originalText = btn.text();
        btn.addClass('saving').text('Clearing...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_smtp_clear_log',
                nonce: scwpData.nonce
            },
            success: function(response) {
                var data = response.data || {};
                btn.removeClass('saving').text(originalText);

                if (response.success) {
                    $('#scwp-smtp-failed-log').html(data.html);
                    showToast(data.message || 'Failed email log cleared.', 'success');
                } else {
                    showToast(data.message || 'Error clearing failed email log.', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text(originalText);
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    // Run plugin performance scan
    $(document).on('click', '#scwp-scan-performance', function(e) {
        e.preventDefault();
        var btn = $(this);
        var originalText = btn.text();
        btn.addClass('saving').text('Scanning...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_performance_scan_plugins',
                nonce: scwpData.nonce
            },
            success: function(response) {
                var data = response.data || {};
                btn.removeClass('saving').text(originalText);

                if (response.success) {
                    $('#scwp-performance-scan-results').html(data.summary);
                    $('#scwp-heavy-plugin-list').html(data.heavy_html);
                    if (data.stats) {
                        $('#scwp-active-plugin-count').text(data.stats.active_count);
                        $('#scwp-heavy-plugin-count').text(data.stats.heavy_count);
                        $('#scwp-performance-score').text(data.stats.performance_score);
                    }
                    showToast(data.message || 'Plugin performance scan completed.', 'success');
                } else {
                    showToast(data.message || 'Error scanning plugins.', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text(originalText);
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    function updateSpeedStats(stats) {
        if (!stats) {
            return;
        }

        var hasPsi = !!stats.has_psi;
        var score = typeof stats.score === 'number' && !isNaN(stats.score) ? stats.score : parseSpeedPercent(stats.score_label);
        var cwv = typeof stats.cwv_score === 'number' && !isNaN(stats.cwv_score) ? stats.cwv_score : parseSpeedPercent(stats.cwv_label);

        if (hasPsi) {
            animateSpeedRing($('#scwp-speed-gauge-performance'), score);
            animateSpeedRing($('#scwp-speed-gauge-cwv'), cwv);
            animateSpeedCount($('#scwp-speed-score'), score, '%');
            animateSpeedCount($('#scwp-speed-cwv-score'), cwv, '%');
        } else {
            $('#scwp-speed-gauge-performance, #scwp-speed-gauge-cwv').attr('data-score', 0);
            $('#scwp-speed-score').text(stats.score_label || '—');
            $('#scwp-speed-cwv-score').text(stats.cwv_label || '—');
        }

        if (typeof stats.active_count !== 'undefined') {
            animateSpeedCount($('#scwp-speed-active-count'), stats.active_count, '');
            $('#scwp-speed-footer-count').text(stats.active_count);
        }

        if (typeof stats.cache_files !== 'undefined') {
            animateSpeedCount($('#scwp-speed-cache-count'), stats.cache_files, '');
        }

        updateSpeedStatusPill(stats);
    }

    function updateSpeedAudit(audit, html) {
        if (html) {
            $('#scwp-speed-audit-results').html(html);
        }

        if (!audit) {
            return;
        }

        if (typeof audit.score !== 'undefined') {
            animateSpeedRing($('#scwp-speed-gauge-performance'), audit.score);
            animateSpeedCount($('#scwp-speed-score'), audit.score, '%');
        }

        if (typeof audit.cwv_score !== 'undefined') {
            animateSpeedRing($('#scwp-speed-gauge-cwv'), audit.cwv_score);
            animateSpeedCount($('#scwp-speed-cwv-score'), audit.cwv_score, '%');
        }
    }

    function setSpeedOptimizations(enabledKeys) {
        if (!Array.isArray(enabledKeys)) {
            return;
        }

        speedBulkUpdating = true;
        $('input[name="speed_optimizations[]"]').each(function() {
            var $input = $(this);
            var isEnabled = enabledKeys.indexOf($input.val()) > -1;
            $input.prop('checked', isEnabled).trigger('change');
        });
        speedBulkUpdating = false;
    }

    function setSpeedSaveStatus(text) {
        var $status = $('#scwp-speed-save-status');
        if ($status.length) {
            $status.text(text);
        }
    }

    function autoSaveSpeedSettings() {
        clearTimeout(speedSaveTimer);
        setSpeedSaveStatus('Saving...');

        speedSaveTimer = setTimeout(function() {
            var enabled = [];
            $('input[name="speed_optimizations[]"]:checked').each(function() {
                enabled.push($(this).val());
            });

            $.ajax({
                url: scwpData.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scwp_save_speed_settings',
                    nonce: scwpData.nonce,
                    speed_optimizations: enabled,
                    revision_limit: $('#scwp-speed-revision-limit').val()
                },
                success: function(response) {
                    if (response.success) {
                        updateSpeedStats(response.data.stats);
                        setSpeedSaveStatus('Saved automatically');
                        showToast('Settings saved automatically', 'success');
                    } else {
                        setSpeedSaveStatus('Save failed');
                        showToast('Error saving settings', 'error');
                    }
                },
                error: function() {
                    setSpeedSaveStatus('Save failed');
                    showToast('Network error. Please try again.', 'error');
                }
            });
        }, 450);
    }

    // Enable ultra fast mode (90+ target)
    $(document).on('click', '#scwp-ultra-fast-mode', function(e) {
        e.preventDefault();
        var btn = $(this);
        var originalText = btn.text();
        btn.addClass('saving').text('Optimizing...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_speed_ultra_fast',
                nonce: scwpData.nonce
            },
            success: function(response) {
                btn.removeClass('saving').text(originalText);
                if (response.success) {
                    setSpeedOptimizations(response.data.enabled || []);
                    updateSpeedStats(response.data.stats);
                    triggerSpeedBoost();
                    $('#scwp-speed-revision-limit').val(5);
                    if (response.data.audit_html) {
                        $('#scwp-speed-audit-results').html(response.data.audit_html);
                    } else if (response.data.audit) {
                        updateSpeedAudit(response.data.audit);
                    }
                    showToast(response.data.message, 'success');
                } else {
                    showToast('Error enabling ultra fast mode', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text(originalText);
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    // Run Google PageSpeed Insights audit
    $(document).on('click', '#scwp-run-speed-audit', function(e) {
        e.preventDefault();
        var btn = $(this);
        var originalText = btn.text();
        btn.addClass('saving').text('Running PSI...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            timeout: 180000,
            data: {
                action: 'scwp_speed_run_audit',
                nonce: scwpData.nonce
            },
            success: function(response) {
                btn.removeClass('saving').text(originalText);
                if (response.success) {
                    updateSpeedStats(response.data.stats);
                    updateSpeedAudit(response.data.audit, response.data.html);
                    showToast(response.data.message || 'PageSpeed audit completed.', 'success');
                } else {
                    var errMsg = (response.data && response.data.message) ? response.data.message : 'Error running PageSpeed audit';
                    if (response.data && response.data.html) {
                        $('#scwp-speed-audit-results').html(response.data.html);
                    }
                    showToast(errMsg, 'error');
                }
            },
            error: function(xhr, status) {
                btn.removeClass('saving').text(originalText);
                var msg = status === 'timeout'
                    ? 'PageSpeed audit timed out. Mobile + desktop checks can take up to 3 minutes.'
                    : 'Network error. Please try again.';
                showToast(msg, 'error');
            }
        });
    });

    // Clear page cache
    $(document).on('click', '#scwp-clear-speed-cache', function(e) {
        e.preventDefault();
        var btn = $(this);
        var originalText = btn.text();
        btn.addClass('saving').text('Clearing...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_speed_clear_cache',
                nonce: scwpData.nonce
            },
            success: function(response) {
                btn.removeClass('saving').text(originalText);
                if (response.success) {
                    updateSpeedStats(response.data.stats);
                    showToast(response.data.message || 'Page cache cleared.', 'success');
                } else {
                    showToast('Error clearing page cache', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text(originalText);
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    // Apply recommended speed optimisations
    $(document).on('click', '#scwp-apply-speed-recommended', function(e) {
        e.preventDefault();
        var btn = $(this);
        var originalText = btn.text();
        btn.addClass('saving').text('Applying...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_speed_apply_recommended',
                nonce: scwpData.nonce
            },
            success: function(response) {
                btn.removeClass('saving').text(originalText);
                if (response.success) {
                    setSpeedOptimizations(response.data.enabled || []);
                    updateSpeedStats(response.data.stats);
                    $('#scwp-speed-revision-limit').val(5);
                    showToast(response.data.message, 'success');
                } else {
                    showToast('Error applying recommended settings', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text(originalText);
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    // Run Site Health checks
    $(document).on('click', '#scwp-refresh-site-health', function(e) {
        e.preventDefault();
        var btn = $(this);
        var originalText = btn.text();
        btn.addClass('saving').text('Checking...');

        $.ajax({
            url: scwpData.ajaxUrl,
            type: 'POST',
            data: {
                action: 'scwp_performance_site_health',
                nonce: scwpData.nonce
            },
            success: function(response) {
                var data = response.data || {};
                btn.removeClass('saving').text(originalText);

                if (response.success) {
                    $('#scwp-site-health-results').html(data.html);
                    if (data.stats) {
                        $('#scwp-site-health-score').text(data.stats.health_score);
                    }
                    showToast(data.message || 'Site Health checks completed.', 'success');
                } else {
                    showToast(data.message || 'Error checking Site Health.', 'error');
                }
            },
            error: function() {
                btn.removeClass('saving').text(originalText);
                showToast('Network error. Please try again.', 'error');
            }
        });
    });

    // Toast notification
    function showToast(message, type) {
        var toast = $('#scwp-toast');
        toast.text(message)
             .removeClass('error show')
             .addClass(type === 'error' ? 'error' : '');

        setTimeout(function() { toast.addClass('show'); }, 10);
        setTimeout(function() { toast.removeClass('show'); }, 3000);
    }

    // Auto-scan performance on page load
    function autoScanPerformance() {
        if ($('#scwp-scan-performance').length) {
            $.ajax({
                url: scwpData.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scwp_performance_scan_plugins',
                    nonce: scwpData.nonce
                },
                success: function(response) {
                    var data = response.data || {};
                    if (response.success) {
                        $('#scwp-performance-scan-results').html(data.summary);
                        $('#scwp-heavy-plugin-list').html(data.heavy_html);
                        if (data.stats) {
                            $('#scwp-active-plugin-count').text(data.stats.active_count);
                            $('#scwp-heavy-plugin-count').text(data.stats.heavy_count);
                            $('#scwp-performance-score').text(data.stats.performance_score);
                        }
                    }
                }
            });
        }
    }

    // Auto-check site health on page load
    function autoCheckSiteHealth() {
        if ($('#scwp-refresh-site-health').length) {
            $.ajax({
                url: scwpData.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'scwp_performance_site_health',
                    nonce: scwpData.nonce
                },
                success: function(response) {
                    var data = response.data || {};
                    if (response.success) {
                        $('#scwp-site-health-results').html(data.html);
                        if (data.stats) {
                            $('#scwp-site-health-score').text(data.stats.health_score);
                        }
                    }
                }
            });
        }
    }

    var scwpDarkModeBound = false;

    function initScwpDarkMode() {
        if ($('.scwp-speed-shell').length || !$('.scwp-wrap').length) {
            return;
        }

        var storageKey = 'scwp_admin_dark_mode';
        var $toggle = $('#scwp-dark-mode-toggle');

        function isDarkEnabled() {
            try {
                return localStorage.getItem(storageKey) === '1';
            } catch (e) {
                return false;
            }
        }

        function applyDarkMode(enabled) {
            $('html, body').toggleClass('scwp-theme-dark', enabled);

            if ($toggle.length) {
                $toggle.toggleClass('is-dark', enabled).attr('aria-pressed', enabled ? 'true' : 'false');
                $toggle.find('.scwp-dark-mode-label').text(enabled ? 'Light mode' : 'Dark mode');
            }
        }

        applyDarkMode(isDarkEnabled());

        if (!scwpDarkModeBound && $toggle.length) {
            scwpDarkModeBound = true;
            $toggle.on('click', function() {
                var next = !isDarkEnabled();

                try {
                    localStorage.setItem(storageKey, next ? '1' : '0');
                } catch (e) {
                    // Ignore storage failures.
                }

                applyDarkMode(next);
            });
        }
    }

    // WordPress syncs #wpcontent / #wpfooter min-height to the admin menu height,
    // which creates blank scroll space below ShadowKrypt content.
    function scwpFixAdminScrollHeights() {
        if (!document.body.classList.contains('scwp-admin-screen')) {
            return;
        }

        ['wpcontent', 'wpbody-content', 'wpfooter'].forEach(function(id) {
            var node = document.getElementById(id);
            if (node && node.style.minHeight) {
                node.style.minHeight = '';
            }
        });
    }

    function scwpWatchAdminScrollHeights() {
        if (!document.body.classList.contains('scwp-admin-screen')) {
            return;
        }

        scwpFixAdminScrollHeights();

        if (window.scwpAdminHeightObserver) {
            return;
        }

        var observer = new MutationObserver(function() {
            scwpFixAdminScrollHeights();
        });

        ['wpcontent', 'wpbody-content', 'wpfooter'].forEach(function(id) {
            var node = document.getElementById(id);
            if (node) {
                observer.observe(node, { attributes: true, attributeFilter: ['style'] });
            }
        });

        window.scwpAdminHeightObserver = observer;
    }

    // Sync toggle state as soon as the footer script runs (no flash on menu change).
    initScwpDarkMode();
    scwpWatchAdminScrollHeights();

    // Initialize on page load
    $(document).ready(function() {
        initScwpDarkMode();
        scwpWatchAdminScrollHeights();
        initSpeedPreloader();
        autoScanPerformance();
        autoCheckSiteHealth();
    });

    $(window).on('load resize', function() {
        scwpWatchAdminScrollHeights();
    });

})(jQuery);
