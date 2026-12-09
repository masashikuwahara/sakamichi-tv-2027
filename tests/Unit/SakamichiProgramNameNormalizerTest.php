<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ProgramNameNormalizer as N;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SakamichiProgramNameNormalizerTest extends TestCase
{
    public function test_width_spaces_and_case_preserve_meaningful_title_parts(): void
    {
        foreach ([
            [' ＴＶ　ＮＥＷＳ ２４ ', 'tvnews24'],
            ['ﾊﾟﾋﾟﾌﾟﾍﾟﾎﾟ', 'パピプペポ'],
            ['ガ', 'ガ'], ['第２回（特番）！', '第2回(特番)!'],
            ['Ａ＆Ｂ／Ｃ', 'a&b/c'], ['Ａ－Ｂ', 'a-b'],
            ['髙橋', '髙橋'], ['高橋', '高橋'], ['齋藤', '齋藤'],
            ['番組・ＳＰ', '番組・sp'], ['番組【再】', '番組【再】'],
            ['番組①', '番組①'], [str_repeat('あ', 255), str_repeat('あ', 255)],
        ] as [$input, $expected]) {
            self::assertSame($expected, N::normalize($input));
            self::assertSame($expected, N::normalize($expected));
        }
        self::assertNotSame(N::normalize('番組SP'), N::normalize('番組'));
        self::assertNotSame(N::normalize('番組①'), N::normalize('番組1'));
    }

    public function test_empty_invalid_and_oversized_keys_are_rejected(): void
    {
        foreach (['', '　 ', "\xFF", "番組\x00", "番組\u{200B}", str_repeat('あ', 256)] as $input) {
            try {
                N::normalize($input);
                self::fail('Expected invalid title');
            } catch (InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }
}
