<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Test\Unit\Cron;

use Magento\Framework\FlagManager;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Mconnect\LowStockDigest\Cron\SendDigest;
use Mconnect\LowStockDigest\Model\Config;
use Mconnect\LowStockDigest\Model\DigestSender;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class SendDigestTest extends TestCase
{
    /**
     * @dataProvider results
     */
    public function testSentDateIsSavedOnlyForASentEmail(string $status, array $expected): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('getFrequency')->willReturn(Config::FREQUENCY_DAILY);
        $sender = $this->createMock(DigestSender::class);
        $sender->expects($this->once())->method('send')->willReturn(['status' => $status, 'message' => '', 'total' => 1]);
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime('2026-12-29 08:05:00'));
        $saved = [];
        $flags = $this->createMock(FlagManager::class);
        $flags->method('saveFlag')->willReturnCallback(function ($code, $value) use (&$saved) {
            $saved[$code] = $value;
            return true;
        });

        (new SendDigest($config, $sender, $flags, $timezone, new NullLogger()))->execute();

        $this->assertSame($expected, $saved);
    }

    public static function results(): array
    {
        $period = ['mconnect_low_stock_digest_last' => 'D:2026-12-29'];
        return [
            'sent' => [DigestSender::STATUS_SENT, $period + ['mconnect_low_stock_digest_sent' => '2026-12-29']],
            'failed' => [DigestSender::STATUS_ERROR, $period],
            'nothing low' => [DigestSender::STATUS_EMPTY, $period],
        ];
    }
}
