<?php

namespace LiturgicalCalendar\Api\Models\RegionalData;

/**
 * The `url` and `url_lang_map` of a calendar row's metadata: the document a row rests on, linked from the
 * messages that report what the row did.
 */
trait LinksToSourceDocument
{
    public readonly ?string $url;

    public readonly ?UrlLangMap $url_lang_map;

    /**
     * Returns an HTML string representing the decree source,
     * with a link to the original decree document.
     *
     * If the decree URL contains a language placeholder, it is replaced with the
     * best language code available from the language map.
     *
     * @param string $lang The ISO 639-1 language code
     *
     * @return string The HTML string representing the decree source
     */
    public function getUrl(string $lang): string
    {
        if (
            null !== $this->url_lang_map
            && null !== $this->url
            && str_contains($this->url, '%s')
        ) {
            $vaticanLangCode = $this->url_lang_map->getBestLangFromMap($lang);
            $url             = sprintf($this->url, $vaticanLangCode);
        } else {
            $url = $this->url;
        }

        // Escape the final value (i.e. after any sprintf interpolation) at the point where it becomes markup.
        // `double_encode: false` keeps this idempotent with the escaping already applied when the model was hydrated.
        $url = htmlspecialchars($url ?? '', ENT_QUOTES, 'UTF-8', false);

        return '<a href="' . $url . '" target="_blank">' . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments') . '</a>';
    }

    /**
     * The row's `url`, sanitized and escaped, or null when the row gives none.
     *
     * @param bool $given Whether the row has a `url` at all.
     * @param mixed $value The row's `url`.
     * @throws \ValueError If the `url` is not a string or is not a valid URL.
     */
    private static function urlFrom(bool $given, mixed $value): ?string
    {
        if (false === $given) {
            return null;
        }
        if (false === is_string($value)) {
            throw new \ValueError('`metadata.url` parameter must be a string');
        }
        $url = filter_var($value, FILTER_SANITIZE_URL);
        if (false === $url) {
            throw new \ValueError('`metadata.url` parameter is not a valid URL');
        }
        return htmlspecialchars($url, ENT_QUOTES);
    }
}
