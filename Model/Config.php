<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * The digest covers the whole catalog, so every value is read at default scope.
 */
class Config
{
    public const MODE_AUTO = 'auto';
    public const MODE_LEGACY = 'legacy';
    public const MODE_MSI = 'msi';

    public const FREQUENCY_DAILY = 'D';
    public const FREQUENCY_WEEKLY = 'W';
    public const FREQUENCY_MONTHLY = 'M';

    private const PREFIX = 'mconnect_low_stock_digest/';
    private const XML_PATH_GENERAL_EMAIL = 'trans_email/ident_general/email';

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'general/enabled');
    }

    public function getSenderIdentity(): string
    {
        $value = trim((string)$this->value('general/sender'));
        return $value !== '' ? $value : 'general';
    }

    /**
     * @return string[]
     */
    public function getRecipients(): array
    {
        $result = [];
        foreach (explode(',', (string)$this->value('general/recipients')) as $email) {
            $email = trim($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result[] = $email;
            }
        }
        if (!$result) {
            $fallback = trim((string)$this->scopeConfig->getValue(self::XML_PATH_GENERAL_EMAIL));
            if ($fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL)) {
                $result[] = $fallback;
            }
        }
        return array_values(array_unique($result));
    }

    public function getFrequency(): string
    {
        $value = (string)$this->value('schedule/frequency');
        return in_array($value, [self::FREQUENCY_DAILY, self::FREQUENCY_WEEKLY, self::FREQUENCY_MONTHLY], true)
            ? $value
            : self::FREQUENCY_DAILY;
    }

    /**
     * 0 = Sunday to 6 = Saturday, same as PHP date('w').
     */
    public function getWeekday(): int
    {
        $value = (int)$this->value('schedule/weekday');
        return ($value >= 0 && $value <= 6) ? $value : 1;
    }

    public function getHour(): int
    {
        $value = (int)$this->value('schedule/hour');
        return ($value >= 0 && $value <= 23) ? $value : 8;
    }

    public function getSourceMode(): string
    {
        $value = (string)$this->value('content/source_mode');
        return in_array($value, [self::MODE_AUTO, self::MODE_LEGACY, self::MODE_MSI], true) ? $value : self::MODE_AUTO;
    }

    public function includeDisabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'content/include_disabled');
    }

    public function onlyInStock(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'content/only_in_stock');
    }

    public function skipEmpty(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'content/skip_empty');
    }

    public function attachCsv(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'content/attach_csv');
    }

    public function getEmailRows(): int
    {
        return $this->boundedInt('content/email_rows', 100, 1000);
    }

    public function getMaxRows(): int
    {
        return $this->boundedInt('content/max_rows', 5000, 50000);
    }

    /**
     * @return mixed
     */
    private function value(string $path)
    {
        return $this->scopeConfig->getValue(self::PREFIX . $path);
    }

    private function boundedInt(string $path, int $default, int $max): int
    {
        $value = (int)$this->value($path);
        if ($value < 1) {
            return $default;
        }
        return $value > $max ? $max : $value;
    }
}
