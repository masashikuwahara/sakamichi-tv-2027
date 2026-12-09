<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\MemberNameNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SakamichiMemberNameNormalizerTest extends TestCase
{
    public function test_width_space_and_ascii_case_are_normalized_without_merging_kanji(): void
    {
        $cases = [
            [' 山田　花子 ', '山田花子'], ['ＡＢＣ１２３', 'abc123'],
            ['AbC 123', 'abc123'], ['ﾔﾏﾀﾞ', 'ヤマダ'], ['ﾊﾟﾋﾟﾌﾟﾍﾟﾎﾟ', 'パピプペポ'],
            ["カ\u{3099}", 'ガ'], ['髙橋', '髙橋'], ['高橋', '高橋'],
            ['齋藤', '齋藤'], ['斎藤', '斎藤'], ['さとう', 'さとう'], ['サトウ', 'サトウ'],
            ['A・B', 'a・b'], ['A-B', 'a-b'], ["山田\t花子", '山田花子'],
            ["葛\u{E0100}", "葛\u{E0100}"], [str_repeat('あ', 100), str_repeat('あ', 100)],
        ];
        foreach ($cases as [$input, $expected]) {
            self::assertSame($expected, MemberNameNormalizer::normalize($input));
            self::assertSame($expected, MemberNameNormalizer::normalize($expected));
        }
        self::assertNotSame(MemberNameNormalizer::normalize('髙橋'), MemberNameNormalizer::normalize('高橋'));
        self::assertNotSame(MemberNameNormalizer::normalize('さとう'), MemberNameNormalizer::normalize('サトウ'));
    }

    public function test_invalid_or_empty_keys_are_rejected(): void
    {
        foreach (['', '　 ', "\xFF", "山\x00田", "山\u{200B}田", str_repeat('あ', 101)] as $input) {
            try {
                MemberNameNormalizer::normalize($input);
                self::fail('Expected invalid normalized key');
            } catch (InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }
}
