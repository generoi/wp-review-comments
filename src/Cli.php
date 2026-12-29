<?php

namespace GeneroWP\ReviewComments;

use WP_CLI;
use WP_Error;

use function WP_CLI\Utils\format_items;

/**
 * `wp review-comments`: list, read, answer and resolve review threads from the
 * command line, through the same calls as the MCP abilities. Replies and
 * status notes are signed "Claude", as over MCP.
 */
class Cli implements Module
{
    public function register(): void
    {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('review-comments', self::class);
        }
    }

    /**
     * Lists review threads.
     *
     * ## OPTIONS
     *
     * [--status=<status>]
     * : Comma-separated statuses (open, in_progress, answered, resolved, wontfix), or all.
     * ---
     * default: open,in_progress,answered
     * ---
     *
     * [--page=<path>]
     * : Only threads on this page path, e.g. /kontakt.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     *   - ids
     *   - count
     * ---
     *
     * ## EXAMPLES
     *
     *     wp review-comments list
     *     wp review-comments list --status=all --format=json
     *
     * @subcommand list
     *
     * @param  list<string>  $args
     * @param  array<string, string>  $assoc
     */
    public function list(array $args, array $assoc): void
    {
        $status = $assoc['status'] === 'all' ? Store::STATUSES : array_map('trim', explode(',', $assoc['status']));
        $unknown = array_diff($status, Store::STATUSES);
        if ($unknown) {
            WP_CLI::error('Unknown status: '.implode(', ', $unknown));
        }

        $threads = Abilities::listThreads(['status' => $status, 'url' => $assoc['page'] ?? '', 'limit' => 500])['threads'];
        $rows = array_map(fn (array $thread) => [
            'id' => $thread['id'],
            'status' => $thread['status'],
            'author' => $thread['author'],
            'device' => $thread['device'],
            'url' => $thread['url'],
            'created' => $thread['created'],
            'replies' => count($thread['replies']),
            'text' => mb_strimwidth(preg_replace('/\s+/', ' ', $thread['text']) ?? '', 0, 80, '…'),
        ], $threads);

        format_items($assoc['format'], $rows, ['id', 'status', 'author', 'device', 'url', 'created', 'replies', 'text']);
    }

    /**
     * Shows one thread with its replies and location, as JSON.
     *
     * ## OPTIONS
     *
     * <id>
     * : Thread ID (a reply's ID shows its thread).
     *
     * @param  list<string>  $args
     */
    public function get(array $args): void
    {
        $result = Abilities::getThread(['id' => (int) $args[0]]);
        if ($result instanceof WP_Error) {
            WP_CLI::error($result->get_error_message());
        }

        WP_CLI::line((string) wp_json_encode($result['thread'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Sets the status of one or more threads.
     *
     * ## OPTIONS
     *
     * <status>
     * : open, in_progress, answered, resolved or wontfix.
     *
     * <id>...
     * : Thread IDs.
     *
     * [--note=<text>]
     * : A reply to add to each thread, signed "Claude".
     *
     * ## EXAMPLES
     *
     *     wp review-comments set-status resolved 3541 3542 --note="Fixed, live now."
     *
     * @subcommand set-status
     *
     * @param  list<string>  $args
     * @param  array<string, string>  $assoc
     */
    public function setStatus(array $args, array $assoc): void
    {
        $status = (string) array_shift($args);
        if (! in_array($status, Store::STATUSES, true)) {
            WP_CLI::error("Unknown status: {$status}");
        }

        $failed = 0;
        foreach ($args as $id) {
            $result = Abilities::setStatus(['id' => (int) $id, 'status' => $status, 'note' => $assoc['note'] ?? '']);
            if ($result instanceof WP_Error) {
                WP_CLI::warning("{$id}: {$result->get_error_message()}");
                $failed++;

                continue;
            }
            WP_CLI::log("{$id}: {$status}");
        }

        $failed
            ? WP_CLI::error(sprintf('%d of %d threads not changed.', $failed, count($args)))
            : WP_CLI::success(sprintf('%d threads set to %s.', count($args), $status));
    }

    /**
     * Replies to a thread, signed "Claude".
     *
     * ## OPTIONS
     *
     * <id>
     * : Thread ID.
     *
     * <text>
     * : The reply.
     *
     * @param  list<string>  $args
     */
    public function reply(array $args): void
    {
        $result = Abilities::reply(['id' => (int) $args[0], 'text' => $args[1]]);
        if ($result instanceof WP_Error) {
            WP_CLI::error($result->get_error_message());
        }

        WP_CLI::success("Replied to {$args[0]}.");
    }
}
