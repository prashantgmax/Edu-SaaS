<?php

namespace Tests\Unit\Support;

use App\Support\Html\ManifestoHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Manifesto XSS sanitizing (roadmap Phase 14, T-06, risk R-08).
 */
class ManifestoHtmlTest extends TestCase
{
    public function test_plain_formatting_is_kept_without_attributes(): void
    {
        $html = '<h3>Goals</h3><p>One <strong>two</strong> <em>three</em> <u>four</u></p><ul><li>a</li></ul><ol><li>b</li></ol><blockquote>c</blockquote>';
        $this->assertSame($html, ManifestoHtml::clean($html));
        $this->assertSame('<p>x</p>', ManifestoHtml::clean('<p class="a" style="color:red" id="b" onclick="evil()" data-x="1" lang="en">x</p>'));
        $this->assertSame('<p>आशा <strong>वर्मा</strong> क्षत्रिय</p>', ManifestoHtml::clean('<p>आशा <strong>वर्मा</strong> क्षत्रिय</p>'));
    }

    public static function attacks(): array
    {
        return array_map(fn (string $html) => [$html], [
            '<script>alert(1)</script>', '<SCRIPT SRC=//evil></SCRIPT>', '<img src=x onerror=alert(1)>', '<svg onload=alert(1)>', '<svg><script>alert(1)</script></svg>',
            '<iframe src="javascript:alert(1)"></iframe>', '<a href="javascript:alert(1)">x</a>', '<a href="https://evil.test">x</a>', '<object data="x"></object>', '<embed src="x">',
            '<form action="//evil"><input name="password"></form>', '<style>*{display:none}</style>', '<link rel="stylesheet" href="//evil">', '<meta http-equiv="refresh" content="0;url=//evil">',
            '<p style="background:url(javascript:alert(1))">x</p>', '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)>', '<noscript><p title="</noscript><img src=x onerror=alert(1)>">',
            '<div onmouseover="alert(1)">x</div>', '<p/onclick=alert(1)>x', "<p\nonclick\n=\nalert(1)>x", '<b onfocus=alert(1) autofocus tabindex=1>x</b>', '<details open ontoggle=alert(1)>x</details>',
            '<template><script>alert(1)</script></template>', '<base href="//evil">', '<video><source onerror=alert(1)></video>', '<!--<img src="--><img src=x onerror=alert(1)//">', '<xss>x</xss>',
            '<textarea><img src=x onerror=alert(1)></textarea>', '<button formaction="javascript:alert(1)">x</button>', '<?php echo 1; ?><? evil ?>', '<![CDATA[<script>alert(1)</script>]]>',
        ]);
    }

    #[DataProvider('attacks')]
    public function test_nothing_dangerous_survives(string $html): void
    {
        $clean = ManifestoHtml::clean('<p>before</p>'.$html.'<p>after</p>');

        // Only allowed elements, and none of them with an attribute.
        preg_match_all('/<\/?([a-z0-9]+)([^>]*)>/i', $clean, $tags, PREG_SET_ORDER);
        foreach ($tags as $tag) {
            $this->assertContains(strtolower($tag[1]), ManifestoHtml::ALLOWED, $clean);
            $this->assertContains(trim($tag[2]), ['', '/'], $clean);
        }
        $this->assertDoesNotMatchRegularExpression('/<(script|img|svg|iframe|a|form|input|style|link|meta|object|embed|math|base)\b/i', $clean);
        $this->assertSame($clean, ManifestoHtml::clean($clean), 'Cleaning again changes nothing.');
        $this->assertStringContainsString('before', $clean);
    }

    public function test_pasted_wrappers_lose_the_tag_but_keep_the_text(): void
    {
        $this->assertSame('onetwo', ManifestoHtml::clean('<div><span style="x">one</span></div><font face="x">two</font>'));
        $this->assertSame('link', ManifestoHtml::clean('<a href="https://example.test">link</a>'));
    }

    public function test_form_input(): void
    {
        $this->assertSame("a &amp; b<br />\nc &lt; d<br />\ne", ManifestoHtml::fromInput("a & b\r\nc < d\re\n"));
        $this->assertSame('<p>a</p>', ManifestoHtml::fromInput('<p onclick="x">a</p>'));
        $once = ManifestoHtml::fromInput("a & b\nc");
        $this->assertSame($once, ManifestoHtml::fromInput($once), 'Shown again and sent again: unchanged.');
        foreach ([null, [], ['<script>'], 5, true] as $odd) {
            $this->assertSame('', ManifestoHtml::fromInput($odd));
        }
    }

    public function test_readable_text(): void
    {
        $this->assertSame("One\nTwo & three", ManifestoHtml::text('<p>One</p><p>Two &amp; three</p>'));
        foreach (['', null, '<p></p>', '<p><br></p>', ' &nbsp; ', '<script>x</script>', '<ul><li></li></ul>'] as $empty) {
            $this->assertSame('', ManifestoHtml::text($empty), json_encode($empty));
        }
    }

    public function test_long_texts_are_not_cut_silently(): void
    {
        $this->assertSame(50000, mb_strlen(ManifestoHtml::text('<p>'.str_repeat('x', 50000).'</p>')));
        $this->assertSame('', ManifestoHtml::clean(str_repeat('x', 600000)), 'Absurd input is refused as a whole.');
    }
}
