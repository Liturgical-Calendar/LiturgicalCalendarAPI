<?php

namespace LiturgicalCalendar\Api\Models\RegionalData;

/**
 * The decree on which a calendar row rests (`CommonDef.json#/definitions/RowDecree`): who issued it, and at least
 * one way of finding the document.
 */
final class RowDecree
{
    public const AUTHORITIES = ['dicastery', 'bishops_conference', 'local_ordinary'];

    private function __construct(
        public readonly string $authority,
        public readonly ?string $protocol,
        public readonly ?string $date,
        public readonly ?string $url,
        public readonly ?string $register_id,
        public readonly ?string $decree_id
    ) {
    }

    /**
     * @param \stdClass $data The decree object, as read from a source file.
     * @return self
     * @throws \ValueError If the authority is missing or unknown, or nothing else is given.
     */
    public static function fromObject(\stdClass $data): self
    {
        /** @var array<string,mixed> $array */
        $array = get_object_vars($data);
        return self::fromArray($array);
    }

    /**
     * @param array<string,mixed> $data The decree, as an associative array.
     * @return self
     * @throws \ValueError If the authority is missing or unknown, or nothing else is given.
     */
    public static function fromArray(array $data): self
    {
        $authority = $data['authority'] ?? null;
        if (!is_string($authority) || !in_array($authority, self::AUTHORITIES, true)) {
            throw new \ValueError('decree.authority must be one of: ' . implode(', ', self::AUTHORITIES));
        }

        $field = static fn (string $key): ?string => isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '' ? $data[$key] : null;

        $decree = new self(
            $authority,
            $field('protocol'),
            $field('date'),
            $field('url'),
            $field('register_id'),
            $field('decree_id')
        );

        if ($decree->protocol === null && $decree->date === null && $decree->url === null && $decree->register_id === null && $decree->decree_id === null) {
            throw new \ValueError('a decree must give more than its authority: a protocol, a date, a url, a register_id or a decree_id');
        }

        return $decree;
    }

    /**
     * The decree as a phrase for a message, e.g. "a decree of the Apostolic See (Prot. N. 291/15)".
     *
     * @return string
     */
    public function citation(): string
    {
        $phrase = match ($this->authority) {
            /**translators: follows "as per" in the message that a celebration was moved */
            'dicastery'          => _('a decree of the Apostolic See'),
            /**translators: follows "as per" in the message that a celebration was moved */
            'bishops_conference' => _('a decree of the Bishops\' Conference'),
            /**translators: follows "as per" in the message that a celebration was moved; also stands for a diocesan liturgical office */
            default              => _('a decree of the diocesan Bishop'),
        };

        if ($this->protocol === null) {
            return $phrase;
        }

        return sprintf(
            /**translators: 1. A decree of an authority, 2. The protocol number of the decree, without "Prot. N." */
            _('%1$s (Prot. N. %2$s)'),
            $phrase,
            htmlspecialchars($this->protocol, ENT_QUOTES, 'UTF-8', false)
        );
    }
}
