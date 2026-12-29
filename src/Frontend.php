<?php

namespace GeneroWP\ReviewComments;

/**
 * A tiny gate on every page. Pages are usually served from a page cache, so
 * it decides in the browser whether to load the overlay: for a review link
 * (?review=), an active guest session (flag cookie), a comment link
 * (#wprc-<id>), an ongoing walkthrough, or an editor (logged-in pages bypass
 * the cache). Only then does it load assets/loader.js, which fetches the rest;
 * every other visitor gets these few hundred bytes and nothing else.
 */
class Frontend implements Module
{
    /** Decides in the browser whether to load the overlay; see the class comment. */
    private const GATE = <<<'JS'
(function(c){var w;try{w=sessionStorage.getItem('wprc_walkthrough')}catch(e){}if(!(c.editor||w||/[?&]review=/.test(location.search)||/(^|; )wprc_on=1/.test(document.cookie)||/^#wprc-\d+$/.test(location.hash)))return;window.wprcConfig=c;var s=document.createElement('script');s.src=c.loader;document.body.appendChild(s)})
JS;

    public const REVIEW_MODE_META = 'wprc_review_mode';

    public function register(): void
    {
        add_action('wp_footer', [$this, 'loader'], 100);
        add_action('admin_bar_menu', [$this, 'adminBar'], 90);
        add_action('admin_post_wprc_review_mode', [$this, 'toggleReviewMode']);
    }

    /**
     * Whether the review buttons show for this editor on every page. Off by
     * default on production, so a live site looks normal to its editors;
     * review links and comment links work either way.
     */
    public static function reviewModeOn(): bool
    {
        if (! Session::isEditor()) {
            return false;
        }
        $choice = get_user_meta(get_current_user_id(), self::REVIEW_MODE_META, true);
        if ($choice === 'on' || $choice === 'off') {
            return $choice === 'on';
        }

        return wp_get_environment_type() !== 'production';
    }

    public function adminBar(\WP_Admin_Bar $bar): void
    {
        if (is_admin() || ! Session::isEditor()) {
            return;
        }
        $on = self::reviewModeOn();
        $bar->add_node([
            'id' => 'wprc-review-mode',
            'title' => $on ? __('Review mode: on', 'wp-review-comments') : __('Review mode: off', 'wp-review-comments'),
            'href' => wp_nonce_url(add_query_arg(['action' => 'wprc_review_mode', 'mode' => $on ? 'off' : 'on', 'back' => rawurlencode(set_url_scheme('//'.($_SERVER['HTTP_HOST'] ?? '').($_SERVER['REQUEST_URI'] ?? '/')))], admin_url('admin-post.php')), 'wprc_review_mode'),
            'meta' => ['title' => __('Show or hide the review comment buttons on the site', 'wp-review-comments')],
        ]);
    }

    public function toggleReviewMode(): void
    {
        check_admin_referer('wprc_review_mode');
        if (! Session::isEditor()) {
            wp_die('', 403);
        }
        update_user_meta(get_current_user_id(), self::REVIEW_MODE_META, ($_GET['mode'] ?? '') === 'on' ? 'on' : 'off');
        wp_safe_redirect(wp_validate_redirect(rawurldecode((string) wp_unslash($_GET['back'] ?? '')), home_url('/')));
        exit;
    }

    public static function scriptUrl(): string
    {
        return plugins_url('assets/overlay.js', WP_REVIEW_COMMENTS_FILE).'?ver='.WP_REVIEW_COMMENTS_VERSION;
    }

    public static function screenshotLibraryUrl(): string
    {
        return plugins_url('assets/vendor/html2canvas-pro.min.js', WP_REVIEW_COMMENTS_FILE).'?ver=2.4.5';
    }

    public function loader(): void
    {
        if (is_admin() || wp_doing_ajax() || is_feed() || is_embed()) {
            return;
        }

        // Same-origin paths, and the nonce and editor flag only when set: this
        // is on every page.
        $config = [
            'rest' => wp_make_link_relative(rest_url(Rest::NAMESPACE)),
            'loader' => wp_make_link_relative(plugins_url('assets/loader.js', WP_REVIEW_COMMENTS_FILE).'?ver='.WP_REVIEW_COMMENTS_VERSION),
        ];
        if (is_user_logged_in()) {
            $config['nonce'] = wp_create_nonce('wp_rest');
        }
        if (self::reviewModeOn()) {
            $config['editor'] = true;
        }
        // Printed through WordPress so Content Security Policy setups add
        // their nonce; the scripts it loads inherit trust ('strict-dynamic').
        wp_print_inline_script_tag(self::GATE.'('.wp_json_encode($config, JSON_UNESCAPED_SLASHES).');', ['id' => 'wprc-loader']);
    }
}
