<?php

declare(strict_types=1);

namespace Posta\Resources;

use Posta\Http;
use Posta\PostaException;

/** Reads and triages the submissions collected by web forms. */
class Messages
{
    public function __construct(private Http $http)
    {
    }

    /**
     * Return a page of messages.
     *
     * `status` is the spam verdict (received, flagged, spam, rejected);
     * `state` is the triage state (new, open, replied, closed, spam).
     * `tag` keeps messages carrying that tag, `priority` is low, normal,
     * high, or urgent, `team_id` keeps messages routed to that team, and
     * `mine` keeps messages assigned to the caller or routed to one of their
     * teams.
     *
     * Each message carries, besides its text `fields`, the routing state set
     * by routing rules or by hand: `tags`, `priority`, `team_id` and `team`
     * (`{id, name}`), `assigned_to` (`{id, name}`), and `matched_rules` (rule
     * UUIDs). A form with questions also stores typed answers in `data`,
     * keyed by question key (numbers stay numbers, checkboxes booleans,
     * multi-choice answers arrays), and the `schema_version` they were
     * validated by.
     *
     * @param array{page?: int, size?: int, form_id?: int, status?: string, state?: string, unread?: bool, q?: string, after?: string, before?: string, tag?: string, priority?: string, team_id?: int, mine?: bool} $options
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function list(array $options = []): array
    {
        return $this->http->getPage(Http::WS . '/messages' . Http::query($options));
    }

    /**
     * Return one message with its fields, attachments, and reply thread.
     *
     * Reading a message marks it read. A single read also lists the routing
     * rules that matched it, by name, in `routed_by` (`[{uuid, name}]`).
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function get(string $uuid): array
    {
        return $this->http->get(Http::WS . '/messages/' . Http::seg($uuid));
    }

    /**
     * Remove a message.
     *
     * @throws PostaException
     */
    public function delete(string $uuid): void
    {
        $this->http->delete(Http::WS . '/messages/' . Http::seg($uuid));
    }

    /**
     * Return total, unread, and spam counts plus the number of forms.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function stats(): array
    {
        return $this->http->get(Http::WS . '/messages/stats');
    }

    /**
     * Return submission volume for the last $days days (default 30).
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function analytics(?int $days = null): array
    {
        return $this->http->get(Http::WS . '/messages/analytics' . Http::query(['days' => $days]));
    }

    /**
     * Answer a message's sender and record the reply on the thread.
     *
     * The reply goes out through the workspace's normal email pipeline.
     *
     * @param array{subject?: string, text?: string, html?: string} $request
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function reply(string $uuid, array $request): array
    {
        return $this->http->post(Http::WS . '/messages/' . Http::seg($uuid) . '/reply', $request);
    }

    /**
     * Move a message through triage.
     *
     * $state is "new", "open", "replied", "closed", or "spam"; $read, when
     * given, also marks it read or unread.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function updateState(string $uuid, string $state, ?bool $read = null): array
    {
        return $this->http->put(
            Http::WS . '/messages/' . Http::seg($uuid) . '/state',
            Http::body(['state' => $state, 'read' => $read])
        );
    }

    /**
     * Give a message to a workspace member, or clear the assignment with null.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function assign(string $uuid, ?int $userId): array
    {
        return $this->http->put(
            Http::WS . '/messages/' . Http::seg($uuid) . '/assign',
            ['user_id' => $userId]
        );
    }

    /**
     * Add and remove tags.
     *
     * Tags are lowercased; a tag in both lists is removed.
     *
     * @param string[] $add
     * @param string[] $remove
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function updateTags(string $uuid, array $add = [], array $remove = []): array
    {
        return $this->http->put(
            Http::WS . '/messages/' . Http::seg($uuid) . '/tags',
            ['add' => array_values($add), 'remove' => array_values($remove)]
        );
    }

    /**
     * Set the priority: "low", "normal", "high", or "urgent".
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function setPriority(string $uuid, string $priority): array
    {
        return $this->http->put(
            Http::WS . '/messages/' . Http::seg($uuid) . '/priority',
            ['priority' => $priority]
        );
    }

    /**
     * Route a message to a team, or clear its team with null.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function setTeam(string $uuid, ?int $teamId): array
    {
        return $this->http->put(
            Http::WS . '/messages/' . Http::seg($uuid) . '/team',
            ['team_id' => $teamId]
        );
    }

    /**
     * Return the tags on recent messages, most used first.
     *
     * @return list<array{tag: string, count: int}>
     * @throws PostaException
     */
    public function tags(): array
    {
        return $this->http->get(Http::WS . '/message-tags') ?? [];
    }

    /**
     * Quarantine a message, and optionally learn a filter from it.
     *
     * With `create_filter`, `kind` (keyword, phrase, email, domain, ip) and
     * `pattern` describe the rule to create, so later submissions like it are
     * caught on arrival.
     *
     * @param array{create_filter?: bool, kind?: string, pattern?: string} $request
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function markSpam(string $uuid, array $request = []): array
    {
        return $this->http->post(Http::WS . '/messages/' . Http::seg($uuid) . '/spam', $request);
    }

    /**
     * Clear the spam verdict on a message.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function markNotSpam(string $uuid): array
    {
        return $this->http->post(Http::WS . '/messages/' . Http::seg($uuid) . '/not-spam');
    }

    /**
     * Download one attachment.
     *
     * Indexes match the order of the message's `attachments`.
     *
     * @return array{data: string, content_type: string}
     * @throws PostaException
     */
    public function downloadAttachment(string $uuid, int $index): array
    {
        return $this->http->download(
            Http::WS . '/messages/' . Http::seg($uuid) . '/attachments/' . Http::seg($index)
        );
    }
}
