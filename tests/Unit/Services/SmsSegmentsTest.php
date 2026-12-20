<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\Sms\SmsSegments;
use PHPUnit\Framework\TestCase;

class SmsSegmentsTest extends TestCase
{
    public function test_gsm7_single_segment(): void
    {
        $count = SmsSegments::count(str_repeat('a', 160));

        $this->assertSame('gsm7', $count['encoding']);
        $this->assertSame(160, $count['length']);
        $this->assertSame(1, $count['segments']);
    }

    public function test_gsm7_multipart(): void
    {
        $count = SmsSegments::count(str_repeat('a', 161));

        $this->assertSame(2, $count['segments']);
        $this->assertSame(153, $count['per_segment']);
    }

    public function test_extension_characters_cost_two(): void
    {
        $this->assertSame(8, SmsSegments::count('{}[]')['length']);
    }

    public function test_unicode_uses_ucs2_limits(): void
    {
        $count = SmsSegments::count(str_repeat('日', 70));

        $this->assertSame('ucs2', $count['encoding']);
        $this->assertSame(1, $count['segments']);

        $this->assertSame(2, SmsSegments::count(str_repeat('日', 71))['segments']);
    }
}
