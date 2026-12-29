<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Cron;

use Magento\Framework\FlagManager;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Mconnect\LowStockDigest\Model\Config;
use Mconnect\LowStockDigest\Model\DigestSender;
use Psr\Log\LoggerInterface;

/**
 * Runs at 5 minutes past every hour. Sends the digest once per day, week or month,
 * at the first run from the configured hour on (store time zone).
 */
class SendDigest
{
    public const FLAG_CODE = 'mconnect_low_stock_digest_last';
    public const FLAG_CODE_SENT = 'mconnect_low_stock_digest_sent';

    /** @var Config */
    private $config;

    /** @var DigestSender */
    private $digestSender;

    /** @var FlagManager */
    private $flagManager;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Config $config,
        DigestSender $digestSender,
        FlagManager $flagManager,
        TimezoneInterface $timezone,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->digestSender = $digestSender;
        $this->flagManager = $flagManager;
        $this->timezone = $timezone;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }
        try {
            $now = $this->timezone->date();
            $periodKey = $this->getDuePeriodKey($now);
            if ($periodKey === null) {
                return;
            }
            if ((string)$this->flagManager->getFlagData(self::FLAG_CODE) === $periodKey) {
                return;
            }
            // Saved first, so a slow or failing mail server never causes a second email in the same period.
            $this->flagManager->saveFlag(self::FLAG_CODE, $periodKey);
            $result = $this->digestSender->send();
            if ($result['status'] === DigestSender::STATUS_SENT) {
                $this->flagManager->saveFlag(self::FLAG_CODE_SENT, $now->format('Y-m-d'));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Low stock digest cron failed: ' . $e->getMessage());
        }
    }

    /**
     * Returns a key for the current period when the digest is due now, or null.
     */
    public function getDuePeriodKey(\DateTimeInterface $now): ?string
    {
        if ((int)$now->format('G') < $this->config->getHour()) {
            return null;
        }
        $frequency = $this->config->getFrequency();
        if ($frequency === Config::FREQUENCY_WEEKLY && (int)$now->format('w') !== $this->config->getWeekday()) {
            return null;
        }
        if ($frequency === Config::FREQUENCY_MONTHLY && (int)$now->format('j') !== 1) {
            return null;
        }
        return $frequency . ':' . $now->format('Y-m-d');
    }
}
