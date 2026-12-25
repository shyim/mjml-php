<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use MjmlPHP\Renderer\PostProcessor\OutlookConditionalMerger;

final class OutlookConditionalMergerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mergeProvider(): iterable
    {
        yield 'adjacent conditionals are merged' => [
            '<![endif]--><!--[if mso | IE]>',
            '',
        ];

        yield 'adjacent conditionals with surrounding content' => [
            "\n    </tr>\n    <![endif]-->\n    <!--[if mso | IE]>\n    </td>",
            "\n    </tr>\n    \n    </td>",
        ];

        yield 'multiple adjacent conditionals in complex HTML' => [
            "</div>\n              <!--[if mso | IE]>\n            </td>\n          <![endif]-->\n              <!--[if mso | IE]>\n        </tr>\n      <![endif]-->\n              <!--[if mso | IE]>\n                  </table>\n                <![endif]-->\n            </td>\n          </tr>\n        </tbody>\n      </table>\n    </div>\n    <!--[if mso | IE]>\n          </td>",
            "</div>\n              <!--[if mso | IE]>\n            </td>\n          \n        </tr>\n      \n                  </table>\n                <![endif]-->\n            </td>\n          </tr>\n        </tbody>\n      </table>\n    </div>\n    <!--[if mso | IE]>\n          </td>",
        ];

        yield 'negation conditional is not merged with following mso conditional' => [
            '<!--[if !mso]><!--><div>a</div><!--<![endif]--><!--[if mso | IE]><div>b</div><![endif]-->',
            '<!--[if !mso]><!--><div>a</div><!--<![endif]--><!--[if mso | IE]><div>b</div><![endif]-->',
        ];
    }

    #[DataProvider('mergeProvider')]
    public function testMergeOutlookConditionals(string $input, string $expected): void
    {
        $result = OutlookConditionalMerger::merge($input);

        self::assertSame($expected, $result);
    }

    public function testConditionalContentWhitespaceIsPreserved(): void
    {
        $input = "<!--[if mso | IE]>\n  <table>\n    <tr>\n  </table>\n<![endif]-->\n<!--[if mso | IE]>\n  <td>\n<![endif]-->";

        self::assertSame(
            "<!--[if mso | IE]>\n  <table>\n    <tr>\n  </table>\n\n  <td>\n<![endif]-->",
            OutlookConditionalMerger::merge($input),
        );
    }

    public function testBodyConditionalContentWhitespaceIsMinified(): void
    {
        $input = "<div>\n<!--[if mso | IE]>\n  <table\n    width=\"600\"\n  >\n    <tr>\n      <td style=\"height:0;line-height:0;\">\n        &nbsp;\n      </td>\n    </tr>\n  </table>\n<![endif]-->\n</div>";

        self::assertSame(
            "<div>\n<!--[if mso | IE]><table width=\"600\" ><tr><td style=\"height:0;line-height:0;\"> &nbsp;\n</td></tr></table><![endif]-->\n</div>",
            OutlookConditionalMerger::minifyConditionalContent($input),
        );
    }
}
