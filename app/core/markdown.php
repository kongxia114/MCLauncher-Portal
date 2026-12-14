<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 轻量安全 Markdown 渲染器：只生成白名单标签，原始 HTML 会被转义。
 * 支持标题、段落、换行、无序/有序列表、引用式链接、自动链接、粗体、斜体、
 * 删除线、行内代码、围栏代码块和分隔线。用于 Release Notes 等文本展示。
 */
class Markdown
{
    public static function render(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (trim($text) === '') {
            return '';
        }
        $lines = explode("\n", $text);
        $count = count($lines);
        $out = [];
        $i = 0;

        while ($i < $count) {
            $line = $lines[$i];

            if (preg_match('/^\s*(`{3,}|~{3,})\s*([A-Za-z0-9_+-]*)\s*$/', $line, $m)) {
                $fenceChar = self::escape($m[1][0]);
                $fenceLen = strlen($m[1]);
                $lang = self::escape($m[2]);
                $code = [];
                $i++;
                while ($i < $count) {
                    if (preg_match('/^\s*' . preg_quote($fenceChar, '/') . '{' . $fenceLen . ',}\s*$/', $lines[$i])) {
                        $i++;
                        break;
                    }
                    $code[] = $lines[$i];
                    $i++;
                }
                $class = $lang !== '' ? ' class="language-' . $lang . '"' : '';
                $out[] = '<pre><code' . $class . '>' . self::escape(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            if (trim($line) === '') {
                $i++;
                continue;
            }

            if (preg_match('/^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m)) {
                $level = min(6, max(2, strlen($m[1]) + 1));
                $tag = 'h' . $level;
                $out[] = '<' . $tag . '>' . self::inline($m[2]) . '</' . $tag . '>';
                $i++;
                continue;
            }

            if (preg_match('/^\s{0,3}[-*+]\s+(.+)$/', $line)) {
                $items = [];
                while ($i < $count && preg_match('/^\s{0,3}[-*+]\s+(.+)$/', $lines[$i], $m)) {
                    $items[] = '<li>' . self::inline($m[1]) . '</li>';
                    $i++;
                }
                $out[] = '<ul>' . implode('', $items) . '</ul>';
                continue;
            }

            if (preg_match('/^\s{0,3}\d+[.)]\s+(.+)$/', $line)) {
                $items = [];
                while ($i < $count && preg_match('/^\s{0,3}\d+[.)]\s+(.+)$/', $lines[$i], $m)) {
                    $items[] = '<li>' . self::inline($m[1]) . '</li>';
                    $i++;
                }
                $out[] = '<ol>' . implode('', $items) . '</ol>';
                continue;
            }

            if (preg_match('/^\s{0,3}([-*_])(?:\s*\1){2,}\s*$/', $line)) {
                $out[] = '<hr>';
                $i++;
                continue;
            }

            $paragraph = [];
            while ($i < $count) {
                $ln = $lines[$i];
                if (trim($ln) === '') {
                    break;
                }
                if (preg_match('/^\s{0,3}(#{1,6})\s+/', $ln)
                    || preg_match('/^\s{0,3}[-*+]\s+/', $ln)
                    || preg_match('/^\s{0,3}\d+[.)]\s+/', $ln)
                    || preg_match('/^\s*(`{3,}|~{3,})/', $ln)
                    || preg_match('/^\s{0,3}([-*_])(?:\s*\1){2,}\s*$/', $ln)) {
                    break;
                }
                $paragraph[] = $ln;
                $i++;
            }
            if (!$paragraph) {
                $i++;
                continue;
            }
            $out[] = '<p>' . self::inline(implode("\n", $paragraph)) . '</p>';
        }

        return implode("\n", $out);
    }

    private static function inline(string $text): string
    {
        $text = self::escape($text);
        $tokens = [];
        $stash = static function (string $html) use (&$tokens): string {
            $key = "\x1A" . count($tokens) . "\x1A";
            $tokens[$key] = $html;
            return $key;
        };

        $text = preg_replace_callback('/`([^`\n]+)`/', static function (array $m) use ($stash): string {
            return $stash('<code>' . $m[1] . '</code>');
        }, $text);

        $text = preg_replace_callback('/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/i', static function (array $m) use ($stash): string {
            return $stash(self::anchor($m[2], $m[1]));
        }, $text);

        $text = preg_replace_callback('/https?:\/\/[^\s<]+/i', static function (array $m) use ($stash): string {
            $url = $m[0];
            $trailing = '';
            while ($url !== '' && preg_match('/[.,;:!?)]$/', $url)) {
                if (substr($url, -1) === ')' && substr_count($url, '(') >= substr_count($url, ')')) {
                    break;
                }
                $trailing = substr($url, -1) . $trailing;
                $url = substr($url, 0, -1);
            }
            if ($url === '') {
                return $m[0];
            }
            return $stash(self::anchor($url, $url)) . $trailing;
        }, $text);

        $text = preg_replace('/\*\*(?!\s)(.+?)(?<!\s)\*\*/s', '<strong>$1</strong>', $text);
        $text = preg_replace('/__(?!\s)(.+?)(?<!\s)__/s', '<strong>$1</strong>', $text);
        $text = preg_replace('/(?<!\*)\*(?!\s)([^*\n]+?)(?<!\s)\*(?!\*)/', '<em>$1</em>', $text);
        $text = preg_replace('/(?<!_)_(?!\s)([^_\n]+?)(?<!\s)_(?!_)/', '<em>$1</em>', $text);
        $text = preg_replace('/~~(?!\s)(.+?)(?<!\s)~~/s', '<del>$1</del>', $text);

        if ($tokens) {
            $text = strtr($text, $tokens);
        }
        return str_replace("\n", "<br>\n", $text);
    }

    private static function anchor(string $url, string $label): string
    {
        if (!preg_match('~^https?://~i', $url)) {
            return $label;
        }
        return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
