<?php

declare(strict_types=1);

namespace Posta\Resources;

use Posta\Http;
use Posta\PostaException;

/**
 * Manages web form endpoints.
 *
 * A form is a public URL a website posts to; its submissions land in the
 * workspace as messages.
 */
class Forms
{
    public function __construct(private Http $http)
    {
    }

    /**
     * Add a form and return it with its public key.
     *
     * `name` is the form's identifier, like "contact-form": lowercase
     * letters, digits and hyphens, at most 63 characters. `display_name` is
     * its label. Pass either; the other is derived.
     *
     * `allowed_origins` with `strict_origin` is the main defence against a
     * copied endpoint. `notify_mode` is "immediate", "hourly", "daily", or
     * "off".
     *
     * `mode` is "inbox" (conversations to answer, the default) or "collect"
     * (responses read as a table; defaults to a daily digest). `fields` are
     * the questions submissions are validated against and stored as typed
     * `data`. Each is an array with `key`, `label` and `type` (text,
     * textarea, email, phone, number, url, date, time, select, multiselect,
     * checkbox, scale, rating, hidden, or "section" to start a new page),
     * and optionally `required`, `role` (sender_email, sender_name,
     * sender_phone, subject, body), `pii`, `min_len`, `max_len`, `min`,
     * `max`, `pattern`, `options`, `display` (radio or dropdown for select;
     * checkboxes or list for multiselect), `min_label`, `max_label`,
     * `placeholder`, `help`, `archived`, and on a section `next` (a later
     * section's key or "submit"). Each option is `{value, label?, goto?}`,
     * where `goto` on a single-choice question names the section the answer
     * leads to, or "submit". Keys are stable: once saved, a key can be
     * archived but not renamed.
     *
     * A `pii` question is hidden in notification emails, never prefilled from
     * links, encrypted at rest when the deployment has an encryption key, and
     * left out of webhooks when `redact_pii_in_webhooks` is set.
     * `unknown_fields` decides what happens to submitted keys the schema does
     * not declare: "keep" (default), "drop", or "reject".
     *
     * The returned form also carries `schema_version`, which increments
     * whenever `fields` changes, and `pii_encrypted`, set when personal-data
     * answers are encrypted at rest and so cannot be filtered or searched.
     *
     * @param array{name?: string, display_name?: string, description?: string, mode?: string, fields?: array<int, array<string, mixed>>, unknown_fields?: string, redact_pii_in_webhooks?: bool, allowed_origins?: string[], strict_origin?: bool, require_nonce?: bool, redirect_url?: string, allow_attachments?: bool, notify_emails?: string[], notify_mode?: string, reply_from?: string, reply_from_name?: string} $request
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function create(array $request): array
    {
        return $this->http->post(Http::WS . '/forms', $request);
    }

    /**
     * Return a page of forms.
     *
     * @param array{page?: int, size?: int} $options
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function list(array $options = []): array
    {
        return $this->http->getPage(Http::WS . '/forms' . Http::query($options));
    }

    /**
     * Return one form.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function get(int $id): array
    {
        return $this->http->get(Http::WS . '/forms/' . Http::seg($id));
    }

    /**
     * Change a form. `status` is "active", "paused", or "archived".
     *
     * `name` (the identifier) and `display_name` (the label) can both change.
     *
     * `fields` replaces the questions; saved keys cannot be removed, so
     * archive them instead. `mode`, `unknown_fields` and
     * `redact_pii_in_webhooks` are as for {@see create()}.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function update(int $id, array $request): array
    {
        return $this->http->put(Http::WS . '/forms/' . Http::seg($id), $request);
    }

    /**
     * Remove a form and the messages collected through it.
     *
     * @throws PostaException
     */
    public function delete(int $id): void
    {
        $this->http->delete(Http::WS . '/forms/' . Http::seg($id));
    }

    /**
     * Issue a new public key.
     *
     * Existing embeds stop working the moment this returns, so update them
     * together.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function rotateKey(int $id): array
    {
        return $this->http->post(Http::WS . '/forms/' . Http::seg($id) . '/rotate-key');
    }

    /**
     * Return paste-ready HTML and fetch() code wired to a form.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function snippet(int $id): array
    {
        return $this->http->get(Http::WS . '/forms/' . Http::seg($id) . '/snippet');
    }

    /**
     * Issue a submission nonce for a form whose `require_nonce` is set.
     *
     * A public endpoint keyed by the form's public key; it needs no credential.
     *
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function nonce(string $publicKey): array
    {
        return $this->http->get('/f/' . Http::seg($publicKey) . '/nonce');
    }

    /**
     * Post a submission to a form's public ingest endpoint.
     *
     * It needs no credential, and always answers success for a stored or
     * silently rejected submission so a spam client learns nothing.
     *
     * @param array<string, mixed> $fields
     * @throws PostaException
     */
    public function submit(string $publicKey, array $fields): void
    {
        $this->http->post('/f/' . Http::seg($publicKey), $fields);
    }
}
