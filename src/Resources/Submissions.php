<?php

declare(strict_types=1);

namespace Posta\Resources;

use Posta\Http;
use Posta\PostaException;

/**
 * Reads a form's responses with their typed answers: pages of submissions,
 * per-question figures, and CSV or JSON exports.
 *
 * Reading needs only the `read` scope. Personal-data answers are exported
 * only to keys with the `admin` scope.
 *
 * Every method takes the same filters. `status` defaults to received and
 * flagged, since spam is not a response; `q`, `after`, `before`, `tag` and
 * `priority` work as for messages. `answers` filters on typed answers, keyed
 * by question key: a plain value means equality (`['department' => 'sales']`),
 * and `['gte' => …, 'lte' => …]` bounds a number, scale, rating, date, or time
 * question (`['nps' => ['gte' => 9]]`). A multi-choice question matches when
 * the value is among the chosen options.
 */
class Submissions
{
    public function __construct(private Http $http)
    {
    }

    /**
     * Return a page of a form's submissions, newest first.
     *
     * Each is a message carrying its typed answers in `data`.
     *
     * @param array{page?: int, size?: int, status?: string, q?: string, after?: string, before?: string, tag?: string, priority?: string, answers?: array<string, string|int|float|bool|array{gte?: string|int|float, lte?: string|int|float}>} $options
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function list(int $formId, array $options = []): array
    {
        return $this->http->getPage(Http::WS . '/form-submissions' . self::query($formId, $options));
    }

    /**
     * Return per-question counts, averages, and recent text answers.
     *
     * The result is `{total, truncated, fields}`; `truncated` means only the
     * newest responses were counted. Each field has `key`, `label`, `type`,
     * `pii` and `answered`, plus `options` (`[{value, label, count}]`) for
     * choice questions, `mean`, `min` and `max` for numeric ones, and
     * `samples` for text ones. `samples_hidden` means text answers are not
     * quoted because they are personal data the caller may not read in bulk.
     *
     * @param array{status?: string, q?: string, after?: string, before?: string, tag?: string, priority?: string, answers?: array<string, string|int|float|bool|array{gte?: string|int|float, lte?: string|int|float}>} $options
     * @return array<string, mixed>
     * @throws PostaException
     */
    public function summary(int $formId, array $options = []): array
    {
        return $this->http->get(Http::WS . '/form-submissions/summary' . self::query($formId, $options)) ?? [];
    }

    /**
     * Download the matching submissions as a CSV (labels as headers) or JSON
     * file.
     *
     * @param string $format "csv" or "json"
     * @param array{status?: string, q?: string, after?: string, before?: string, tag?: string, priority?: string, answers?: array<string, string|int|float|bool|array{gte?: string|int|float, lte?: string|int|float}>} $options
     * @return array{data: string, content_type: string}
     * @throws PostaException
     */
    public function export(int $formId, string $format = 'csv', array $options = []): array
    {
        return $this->http->download(
            Http::WS . '/form-submissions/export' . self::query($formId, $options, ['format' => $format])
        );
    }

    /**
     * Turn submission filters into the API's query string.
     *
     * Answer filters become `field.<key>=<value>`, or `field.<key>[gte]` and
     * `field.<key>[lte]` for a range. They are flat keys, so
     * http_build_query sends the brackets literally (percent-encoded) rather
     * than as nested arrays.
     *
     * @param array<string, mixed> $options
     * @param array<string, mixed> $extra
     */
    private static function query(int $formId, array $options, array $extra = []): string
    {
        $answers = $options['answers'] ?? [];
        unset($options['answers']);
        $params = array_merge(['form_id' => $formId], $options, $extra, ['form_id' => $formId]);
        foreach ($answers as $key => $value) {
            if (is_array($value)) {
                foreach (['gte', 'lte'] as $bound) {
                    if (isset($value[$bound])) {
                        $params['field.' . $key . '[' . $bound . ']'] = $value[$bound];
                    }
                }
            } else {
                $params['field.' . $key] = $value;
            }
        }
        return Http::query($params);
    }
}
