<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Turns one of our own pages into parts the phone draws with its own components (mobile/src/page.tsx).
 * One page, written once, then looks and works the same in the browser and in the app.
 *
 * A part: e = kind, k = style names, c = what is inside, y = inline style. Text is a plain string.
 */
class Native
{
    /** Style names the phone knows. Others are only for the website. */
    private const NAMES = ['card', 'stat', 'note', 'bad', 'warn', 'row', 'between', 'grow', 'grid', 'g2', 'g3', 'g4', 'stack', 'cols', 'list', 'tile', 'nudge', 'nudge-soft', 'small', 'chips', 'photos', 'meter', 'full', 'lead', 'muted', 'num', 'empty', 'tag', 'good', 'warning', 'critical', 'btn', 'alt', 'red', 'gold', 'dark', 'sm', 'big', 'who', 'head', 'verdict', 'ic', 'product', 'products', 'pic', 'cost', 'pick', 'plan', 'price', 'best', 'bubble', 'staff', 'treat', 'insights', 'switches', 'legend', 'chart', 'drawing', 'cell', 'fields', 'wide', 'plainset', 'link', 'sum', 'board', 'stacks', 'sky', 'skynow', 'skytemp', 'skyfacts', 'skydays', 'job', 'jobdo', 'dose', 'fact', 'val', 'opt', 'ring', 'farmed'];

    private int $drawn = 0;

    private const STYLES = ['width', 'height', 'background', 'color'];

    private const DATA = ['add-line', 'all', 'fill', 'value', 'default', 'go', 'wait-for', 'rates', 'base', 'rate-said'];

    private int $n = 0;

    private DOMDocument $dom;

    /** @return array{title: string, actions: array, body: array} */
    public static function page(string $html): array
    {
        return (new self)->read($html);
    }

    private function read(string $html): array
    {
        $this->dom = new DOMDocument;
        $was = libxml_use_internal_errors(true);
        $this->dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($was);
        $main = $this->dom->getElementsByTagName('main')->item(0) ?? $this->dom->getElementsByTagName('body')->item(0);
        if (! $main) {
            return ['title' => '', 'actions' => [], 'body' => []];
        }
        $title = '';
        $actions = [];
        foreach (iterator_to_array($main->childNodes) as $top) {
            if ($top instanceof DOMElement && in_array('top', $this->names($top), true)) {
                $title = trim($top->getElementsByTagName('h1')->item(0)?->textContent ?? '');
                $rows = array_values(array_filter(iterator_to_array($top->childNodes), fn ($x) => $x instanceof DOMElement));
                $actions = array_values(array_filter($this->inside($rows[1] ?? $rows[0]), fn ($p) => is_array($p) && ($p['e'] !== 'btn' || ($p['c'] ?? []))));
                $main->removeChild($top);
            }
        }

        foreach ($main->getElementsByTagName('meta') as $m) {
            $again = (int) $m->getAttribute('content');
        }

        return (isset($again) ? ['again' => max(3, $again)] : []) + ['title' => $title ?: trim($main->getElementsByTagName('h1')->item(0)?->textContent ?? ''), 'actions' => $actions, 'body' => $this->inside($main)];
    }

    private function names(DOMElement $el): array
    {
        return preg_split('/\s+/', trim($el->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY);
    }

    private function inside(DOMNode $node): array
    {
        $out = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $text = preg_replace('/\s+/u', ' ', $child->data);
                if ($text !== '' && ($text !== ' ' || $out)) {
                    $out[] = $text;
                }
            } elseif ($child instanceof DOMElement && ($part = $this->part($child)) !== null) {
                $out[] = $part;
            }
        }
        while ($out && end($out) === ' ') {
            array_pop($out);
        }

        return $out;
    }

    private function part(DOMElement $el): array|string|null
    {
        $tag = strtolower($el->tagName);
        $names = $this->names($el);
        if (in_array($tag, ['script', 'style', 'template', 'dialog', 'datalist', 'noscript', 'link', 'meta', 'caption', 'nav'], true) && ! ($tag === 'nav' && in_array('chips', $names, true))) {
            return null;
        }
        if ($el->hasAttribute('hidden') || array_intersect($names, ['sr', 'tip', 'jump', 'bell', 'menu', 'tour', 'skip'])) {
            return null;
        }
        // The map with the pin is drawn by the phone itself.
        if ($tag === 'form' && in_array('pinning', $names, true)) {
            return ['e' => 'btn', 'k' => ['btn'], 'u' => '/admin/place', 'c' => ['Set the place on the map']];
        }
        $p = match ($tag) {
            'br' => "\n",
            'svg' => $this->drawing($el, $names),
            'img' => $this->picture($el),
            'hr' => ['e' => 'hr'],
            'input' => $this->input($el),
            'select' => $this->select($el),
            'textarea' => ['e' => 'input', 't' => 'textarea', 'i' => ++$this->n, 'n' => $el->getAttribute('name'), 'v' => $el->textContent],
            'button' => $this->button($el, $names),
            'a' => ['e' => in_array('btn', $names, true) ? 'btn' : 'a', 'u' => $this->local($el->getAttribute('href')), 'on' => $el->hasAttribute('aria-current') ?: null, 'c' => $this->inside($el)],
            'form' => $this->form($el),
            'label' => ['e' => 'label', 'c' => $this->inside($el)],
            'details' => $this->details($el),
            'table' => $this->table($el),
            'ul', 'ol' => ['e' => 'list', 'o' => $tag === 'ol' ?: null, 'c' => $this->inside($el)],
            'li' => ['e' => 'li', 'c' => $this->inside($el)],
            'h1', 'h2', 'h3', 'h4', 'legend' => ['e' => 'h', 'z' => $tag === 'h1' ? 1 : (in_array($tag, ['h2', 'legend'], true) ? 2 : 3), 'c' => $this->inside($el)],
            'p' => ['e' => 'p', 'c' => $this->inside($el)],
            'b', 'strong' => ['e' => 'b', 'c' => $this->inside($el)],
            's' => ['e' => 's', 'c' => $this->inside($el)],
            'span', 'small', 'i', 'em', 'code', 'time', 'kbd', 'abbr', 'sup', 'sub' => ['e' => 'span', 'c' => $this->inside($el)],
            'pre' => ['e' => 'p', 'c' => [$el->textContent]],
            default => ['e' => 'div', 'c' => $this->inside($el)],
        };
        if (! is_array($p)) {
            return $p;
        }
        if ($tag === 'small') {
            $names[] = 'small';
        }
        if ($keep = array_values(array_unique(array_intersect($names, self::NAMES)))) {
            $p['k'] = $keep;
        }
        if ($style = $this->style($el)) {
            $p['y'] = $style;
        }
        foreach (self::DATA as $d) {
            if ($el->hasAttribute("data-$d")) {
                $p['d'][$d] = $el->getAttribute("data-$d");
            }
        }
        if ($el->hasAttribute('id')) {
            $p['id'] = $el->getAttribute('id');
        }
        foreach (['required' => 'rq', 'disabled' => 'off'] as $attribute => $short) {
            if ($el->hasAttribute($attribute)) {
                $p[$short] = true;
            }
        }
        if ($p['e'] === 'div' && ! $p['c'] && ! $style && ! array_intersect($names, ['meter', 'pic'])) {
            return null;
        }

        return array_filter($p, fn ($v) => $v !== null);
    }

    /** Our own drawings go along with the page, because the phone cannot show an SVG file as a photo. */
    private function picture(DOMElement $el): ?array
    {
        $src = $this->local($el->getAttribute('src'));
        if (preg_match('~^/img/art/([a-z0-9_.-]+\.svg)~', $src, $m) && is_file($file = public_path('img/art/'.$m[1]))) {
            if (++$this->drawn > 10) {
                return null; // a long list stays light on the phone
            }

            return ['e' => 'svg', 'x' => preg_replace('~<title>.*?</title>| role="img"~s', '', file_get_contents($file)), 'alt' => $el->getAttribute('alt')];
        }

        return ['e' => 'img', 'src' => $src, 'alt' => $el->getAttribute('alt')];
    }

    /** Links and pictures on our own address, without the host. */
    private function local(string $url): string
    {
        // Our own address, or a farm's own name before it, is left out: the app opens those pages itself.
        $hosts = preg_quote(request()->getHost(), '~').'|(?:[a-z0-9-]+\.)?'.preg_quote((string) config('farm.domain'), '~');

        return preg_match("~^https?://(?:$hosts)(?::\d+)?(?=[/?#]|$)~i", $url, $m) ? (substr($url, strlen($m[0])) ?: '/') : $url;
    }

    private function style(DOMElement $el): array
    {
        $out = [];
        foreach (explode(';', $el->getAttribute('style')) as $rule) {
            [$name, $value] = array_map('trim', explode(':', $rule, 2) + [1 => '']);
            if ($name === 'grid-column') {
                $out[$name] = 'all';
            } elseif (in_array($name, self::STYLES, true) && preg_match('/^(-?[\d.]+(px|%)?|#[0-9a-f]{3,8}|var\(--[a-z-]+\)|[a-z]+)$/i', $value)) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    private function drawing(DOMElement $el, array $names): array
    {
        if (in_array('i', $names, true)) {
            static $icons;
            $icons ??= array_flip(config('icons'));

            return ['e' => 'icon', 'n' => $icons[$el->getElementsByTagName('path')->item(0)?->getAttribute('d')] ?? 'sprout', 'z' => (int) $el->getAttribute('width') ?: 20];
        }
        // The circle that shows a score: only its number is needed.
        foreach ($el->getElementsByTagName('circle') as $c) {
            if ($c->hasAttribute('pathlength') && preg_match('/^([\d.]+) /', $c->getAttribute('stroke-dasharray'), $m)) {
                return ['e' => 'ring', 'v' => (float) $m[1]];
            }
        }
        // The HTML reader makes attribute names small, and drawings need them as written.
        $svg = strtr($this->dom->saveXML($el), ['viewbox=' => 'viewBox=', 'preserveaspectratio=' => 'preserveAspectRatio=', 'patternunits=' => 'patternUnits=', 'patterntransform=' => 'patternTransform=', 'gradientunits=' => 'gradientUnits=', 'markerwidth=' => 'markerWidth=', 'markerheight=' => 'markerHeight=', 'refx=' => 'refX=', 'refy=' => 'refY=', 'textlength=' => 'textLength=', '<lineargradient' => '<linearGradient', '</lineargradient' => '</linearGradient', '<clippath' => '<clipPath', '</clippath' => '</clipPath']);
        $svg = preg_replace('/ (class|data-[a-z-]+|role|aria-[a-z]+|tabindex)="[^"]*"/', '', $svg);

        return ['e' => 'svg', 'x' => $svg, 'alt' => $el->getAttribute('aria-label')];
    }

    private function input(DOMElement $el): ?array
    {
        $type = strtolower($el->getAttribute('type')) ?: 'text';
        $name = $el->getAttribute('name');
        if ($type === 'hidden') {
            return in_array($name, ['_token', '_farm'], true) ? null : ['e' => 'input', 't' => 'hidden', 'i' => ++$this->n, 'n' => $name, 'v' => $el->getAttribute('value')];
        }
        $p = ['e' => 'input', 't' => $type, 'i' => ++$this->n, 'n' => $name, 'v' => $el->hasAttribute('value') ? $el->getAttribute('value') : (in_array($type, ['checkbox', 'radio'], true) ? 'on' : ''), 'on' => $el->hasAttribute('checked') ?: null, 'many' => $el->hasAttribute('multiple') ?: null];
        foreach (['min' => 'min', 'max' => 'max', 'maxlength' => 'len', 'placeholder' => 'ph', 'aria-label' => 'say', 'step' => 'step'] as $attribute => $short) {
            if ($el->hasAttribute($attribute)) {
                $p[$short] = $el->getAttribute($attribute);
            }
        }
        // Suggestions that belong to the box, such as currencies.
        if ($list = $el->getAttribute('list')) {
            foreach ($this->dom->getElementsByTagName('datalist') as $d) {
                if ($d->getAttribute('id') === $list) {
                    foreach ($d->getElementsByTagName('option') as $o) {
                        $p['tips'][] = $o->getAttribute('value');
                    }
                }
            }
        }

        return $p;
    }

    private function select(DOMElement $el): array
    {
        $options = [];
        $value = null;
        foreach ($el->getElementsByTagName('option') as $o) {
            $text = trim(preg_replace('/\s+/u', ' ', $o->textContent));
            $v = $o->hasAttribute('value') ? $o->getAttribute('value') : $text;
            $options[] = [$v, $text];
            if ($o->hasAttribute('selected')) {
                $value = $v;
            }
        }

        return ['e' => 'select', 'i' => ++$this->n, 'n' => $el->getAttribute('name'), 'v' => $value ?? ($options[0][0] ?? ''), 'o' => $options, 'say' => $el->getAttribute('aria-label') ?: null, 'd' => str_contains($el->getAttribute('onchange'), 'submit') ? ['go' => ''] : null];
    }

    private function button(DOMElement $el, array $names): array
    {
        if ($el->hasAttribute('data-help')) {
            return ['e' => 'help', 'x' => $el->getAttribute('data-help'), 'cycle' => $el->hasAttribute('data-cycle') ? (int) $el->getAttribute('data-cycle') : null];
        }
        $p = ['e' => 'btn', 'c' => $this->inside($el)];
        if (str_contains($el->getAttribute('onclick'), 'print')) {
            return $p + ['act' => 'print'];
        }
        if ($el->getAttribute('type') !== 'button') {
            $p += ['act' => 'send', 'n' => $el->getAttribute('name') ?: null, 'v' => $el->getAttribute('name') ? $el->getAttribute('value') : null, 'to' => $el->getAttribute('form') ?: null];
        }

        return $p;
    }

    private function form(DOMElement $el): array
    {
        return ['e' => 'form', 'a' => $this->local($el->getAttribute('action')), 'm' => strtolower($el->getAttribute('method')) === 'post' ? 'post' : 'get', 'ask' => $el->getAttribute('data-confirm') ?: null, 'c' => $this->inside($el)];
    }

    private function details(DOMElement $el): array
    {
        $head = [];
        foreach (iterator_to_array($el->childNodes) as $child) {
            if ($child instanceof DOMElement && $child->tagName === 'summary') {
                $head = $this->inside($child);
                $el->removeChild($child);
            }
        }

        return ['e' => 'fold', 'open' => $el->hasAttribute('open') ?: null, 'h' => $head, 'c' => $this->inside($el)];
    }

    private function table(DOMElement $el): array
    {
        $rows = [];
        $id = null;
        foreach ($el->getElementsByTagName('tr') as $tr) {
            $id = $tr->parentNode instanceof DOMElement && $tr->parentNode->getAttribute('id') ? $tr->parentNode->getAttribute('id') : $id;
            $cells = [];
            foreach ($tr->childNodes as $td) {
                if ($td instanceof DOMElement && in_array($td->tagName, ['td', 'th'], true)) {
                    $cells[] = array_filter(['c' => $this->inside($td), 'th' => $td->tagName === 'th' ?: null, 'k' => array_values(array_intersect($this->names($td), self::NAMES)) ?: null, 'span' => (int) $td->getAttribute('colspan') ?: null, 'lb' => $td->getAttribute('data-label') ?: null], fn ($v) => $v !== null);
                }
            }
            if ($cells) {
                $rows[] = array_filter(['k' => array_values(array_intersect($this->names($tr), self::NAMES)) ?: null, 'c' => $cells]);
            }
        }

        return ['e' => 'table', 'lines' => $id, 'c' => $rows];
    }
}
