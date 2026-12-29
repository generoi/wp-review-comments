<?php

namespace GeneroWP\ReviewComments;

use WP_HTML_Tag_Processor;
use WP_Post;

/**
 * Questions to reviewers, written in the page itself.
 *
 * A Group block marked as a review question (assets/question.js) gets an open
 * thread pinned to it when its page is saved, so it is counted, listed and
 * gone through like any comment. A guest's reply makes it "answered" (see
 * Store::createComment). The block's HTML anchor ties the two together.
 */
class Questions implements Module
{
    /** The block's anchor, on the thread of a question. */
    public const META = '_wprc_question';

    public function register(): void
    {
        add_action('enqueue_block_editor_assets', [$this, 'editorScript']);
        add_action('save_post', [self::class, 'sync'], 20, 2);
    }

    public function editorScript(): void
    {
        wp_enqueue_script(
            'wprc-question',
            plugins_url('assets/question.js', WP_REVIEW_COMMENTS_FILE),
            ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n'],
            WP_REVIEW_COMMENTS_VERSION,
            true
        );
    }

    /**
     * Give each question on a published page its thread. A question taken off
     * the page is trashed, or resolved when someone has answered it.
     */
    public static function sync(int $postId, WP_Post $post): void
    {
        if ($post->post_status !== 'publish' || $post->post_type === Store::COMMENT || wp_is_post_revision($postId)) {
            return;
        }
        $threads = self::threads($postId);
        $questions = str_contains($post->post_content, '"reviewQuestion":true') ? self::find(parse_blocks($post->post_content)) : [];

        foreach ($questions as $anchor => $text) {
            $anchor = (string) $anchor;
            $thread = $threads[$anchor] ?? null;
            unset($threads[$anchor]);
            if (! $thread) {
                self::create($post, $anchor, $text);

                continue;
            }
            if ($thread->post_status === 'trash') {
                wp_untrash_post($thread->ID);
                wp_update_post(['ID' => $thread->ID, 'post_status' => 'publish']);
            }
            if ($thread->post_content !== $text) {
                Store::updateText($thread->ID, $text);
            }
        }

        foreach ($threads as $thread) {
            if ($thread->post_status === 'trash') {
                continue;
            }
            Store::replies($thread->ID) ? Store::setStatus($thread->ID, 'resolved') : wp_trash_post($thread->ID);
        }
    }

    /**
     * Text of each question, by anchor: its first heading, or its first words.
     *
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array<string, string>
     */
    public static function find(array $blocks): array
    {
        $found = [];
        foreach ($blocks as $block) {
            if (! empty($block['attrs']['metadata']['reviewQuestion'])) {
                $tag = new WP_HTML_Tag_Processor((string) $block['innerHTML']);
                $anchor = $tag->next_tag() ? (string) $tag->get_attribute('id') : '';
                $html = serialize_block($block);
                $heading = preg_match('#<h([1-6])\b[^>]*>(.*?)</h\1>#s', $html, $match) ? $match[2] : '';
                $text = trim(html_entity_decode(wp_strip_all_tags($heading), ENT_QUOTES))
                    ?: wp_trim_words(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES), 20, '…');
                if ($anchor !== '' && $text !== '') {
                    $found[$anchor] = $text;
                }
            }
            $found += self::find($block['innerBlocks'] ?? []);
        }

        return $found;
    }

    private static function create(WP_Post $post, string $anchor, string $text): void
    {
        $author = wp_get_current_user()->display_name ?: get_the_author_meta('display_name', (int) $post->post_author);
        Store::createComment([
            'text' => $text,
            'author_name' => $author ?: get_bloginfo('name'),
            'question' => $anchor,
            'url' => (string) get_permalink($post),
            'page_title' => $post->post_title,
            'post_id' => $post->ID,
            'selector' => '[id="'.addcslashes($anchor, '"\\').'"]',
            'heading' => $text,
            'block' => 'wp-block-group',
        ]);
    }

    /** @return array<string, WP_Post> */
    private static function threads(int $postId): array
    {
        $threads = [];
        foreach (get_posts([
            'post_type' => Store::COMMENT,
            'post_status' => ['publish', 'trash'],
            'post_parent' => 0,
            'posts_per_page' => -1,
            'meta_query' => [
                ['key' => '_wprc_post_id', 'value' => $postId],
                ['key' => self::META, 'compare' => 'EXISTS'],
            ],
        ]) as $thread) {
            $threads[(string) get_post_meta($thread->ID, self::META, true)] = $thread;
        }

        return $threads;
    }
}
