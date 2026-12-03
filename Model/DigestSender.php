<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Model;

use Magento\Framework\Escaper;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Psr\Log\LoggerInterface;

class DigestSender
{
    public const TEMPLATE_ID = 'mconnect_low_stock_digest';

    public const STATUS_SENT = 'sent';
    public const STATUS_EMPTY = 'empty';
    public const STATUS_ERROR = 'error';

    /** @var Config */
    private $config;

    /** @var LowStockProvider */
    private $provider;

    /** @var CsvBuilder */
    private $csvBuilder;

    /** @var Mailer */
    private $mailer;

    /** @var Escaper */
    private $escaper;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Config $config,
        LowStockProvider $provider,
        CsvBuilder $csvBuilder,
        Mailer $mailer,
        Escaper $escaper,
        TimezoneInterface $timezone,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->provider = $provider;
        $this->csvBuilder = $csvBuilder;
        $this->mailer = $mailer;
        $this->escaper = $escaper;
        $this->timezone = $timezone;
        $this->logger = $logger;
    }

    /**
     * Builds and sends the digest now. Never throws.
     *
     * @return array{status: string, message: string, total: int}
     */
    public function send(): array
    {
        try {
            $recipients = $this->config->getRecipients();
            if (!$recipients) {
                return $this->result(
                    self::STATUS_ERROR,
                    'No recipient set and no General Contact email configured.',
                    0
                );
            }

            $total = $this->provider->count();
            if ($total === 0 && $this->config->skipEmpty()) {
                return $this->result(self::STATUS_EMPTY, 'No product is below its notify quantity. No email sent.', 0);
            }

            $rows = $total > 0 ? $this->provider->getItems($this->config->getMaxRows()) : [];
            $isMsi = $this->provider->getMode() === Config::MODE_MSI;
            $date = $this->timezone->date()->format('Y-m-d');
            $csv = ($this->config->attachCsv() && $rows) ? $this->csvBuilder->build($rows) : null;

            $this->mailer->send(
                self::TEMPLATE_ID,
                $this->buildVars($rows, $total, $isMsi, $date, $csv !== null),
                $recipients,
                $this->config->getSenderIdentity(),
                $csv,
                'low-stock-' . $date . '.csv'
            );

            return $this->result(
                self::STATUS_SENT,
                sprintf('Low stock digest sent to %s with %d item(s).', implode(', ', $recipients), $total),
                $total
            );
        } catch (\Throwable $e) {
            return $this->result(self::STATUS_ERROR, 'Low stock digest failed: ' . $e->getMessage(), 0);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, string>
     */
    private function buildVars(array $rows, int $total, bool $isMsi, string $date, bool $hasCsv): array
    {
        $shown = array_slice($rows, 0, $this->config->getEmailRows());
        $cell = 'style="border:1px solid #cccccc;padding:4px 8px;text-align:left"';
        $html = '<table cellpadding="0" cellspacing="0" style="border-collapse:collapse">';
        $html .= '<tr>';
        $headers = [__('SKU'), __('Product')];
        if ($isMsi) {
            $headers[] = __('Source');
        }
        $headers[] = __('Qty');
        $headers[] = __('Notify Below');
        $headers[] = __('Stock Status');
        foreach ($headers as $header) {
            $html .= '<th ' . $cell . '>' . $this->escaper->escapeHtml((string)$header) . '</th>';
        }
        $html .= '</tr>';
        foreach ($shown as $row) {
            $html .= '<tr>';
            $html .= '<td ' . $cell . '>' . $this->escaper->escapeHtml((string)$row['sku']) . '</td>';
            $html .= '<td ' . $cell . '>' . $this->escaper->escapeHtml((string)$row['name']) . '</td>';
            if ($isMsi) {
                $source = (string)$row['source_name'] !== '' ? $row['source_name'] : $row['source_code'];
                $html .= '<td ' . $cell . '>' . $this->escaper->escapeHtml((string)$source) . '</td>';
            }
            $html .= '<td ' . $cell . '>' . $this->csvBuilder->formatQty((float)$row['qty']) . '</td>';
            $html .= '<td ' . $cell . '>' . $this->csvBuilder->formatQty((float)$row['notify_qty']) . '</td>';
            $html .= '<td ' . $cell . '>'
                . $this->escaper->escapeHtml((string)($row['is_in_stock'] ? __('In Stock') : __('Out of Stock')))
                . '</td>';
            $html .= '</tr>';
        }
        $html .= '</table>';
        if (!$shown) {
            $html = '<p>' . $this->escaper->escapeHtml((string)__('No product is below its notify quantity.')) . '</p>';
        }

        $more = '';
        if ($total > count($shown)) {
            $more = (string)__(
                'The email shows the first %1 of %2 items.',
                count($shown),
                $total
            );
            if ($hasCsv) {
                $more .= ' ' . (string)__('The attached CSV holds %1 items.', count($rows));
            }
        }

        return [
            'total' => (string)$total,
            'date' => $date,
            'rows_html' => $html,
            'more_line' => $more,
            'source_label' => $isMsi ? (string)__('MSI source items, one row per source') : (string)__('Legacy stock items'),
        ];
    }

    /**
     * @return array{status: string, message: string, total: int}
     */
    private function result(string $status, string $message, int $total): array
    {
        if ($status === self::STATUS_ERROR) {
            $this->logger->error($message);
        } else {
            $this->logger->info($message);
        }
        return ['status' => $status, 'message' => $message, 'total' => $total];
    }
}
