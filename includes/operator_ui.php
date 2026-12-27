<?php
declare(strict_types=1);

/** Small pieces shared by the operator pages. */

/** A row of filter links: ?<param>=value. @param array<string,string> $options value => label */
function seg_links(array $options, string $current, string $param = 'filter', string $label = 'Filter', array $keep = []): string
{
    $out = '<nav class="seg" aria-label="' . h($label) . '">';
    foreach ($options as $value => $text) {
        $q = $keep + ($value === array_key_first($options) ? [] : [$param => $value]);   // $keep: other query values to carry along
        $href = '?' . http_build_query($q);
        $out .= '<a href="' . h($href) . '" aria-selected="' . ($value === $current ? 'true' : 'false') . '">' . h($text) . '</a>';
    }
    return $out . '</nav>';
}

/** Reads a filter from the query string and falls back to the first option when it is not one of them. */
function pick_filter(array $options, string $param = 'filter'): string
{
    $v = $_GET[$param] ?? '';
    return is_string($v) && isset($options[$v]) ? $v : (string) array_key_first($options);
}

function pill(string $text, string $class = ''): string
{
    return '<span class="pill ' . h($class) . '">' . h($text) . '</span>';
}

/** Data handed to assets/js/operator-pages.js. */
function page_data(array $data): string
{
    return '<script type="application/json" id="pageData">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PARTIAL_OUTPUT_ON_ERROR) . '</script>';
}

function icon_box(string $id): string
{
    return '<span class="icon-box"><svg class="ic"><use href="#i-' . h($id) . '"/></svg></span>';
}
