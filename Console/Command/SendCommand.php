<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Console\Cli;
use Mconnect\LowStockDigest\Model\Config;
use Mconnect\LowStockDigest\Model\CsvBuilder;
use Mconnect\LowStockDigest\Model\DigestSender;
use Mconnect\LowStockDigest\Model\LowStockProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento mconnect:lowstock:send [--dry-run] [--limit=50]
 */
class SendCommand extends Command
{
    private const OPTION_DRY_RUN = 'dry-run';
    private const OPTION_LIMIT = 'limit';

    /** @var DigestSender */
    private $digestSender;

    /** @var LowStockProvider */
    private $provider;

    /** @var State */
    private $appState;

    /** @var Config */
    private $config;

    /** @var CsvBuilder */
    private $csvBuilder;

    public function __construct(
        DigestSender $digestSender,
        LowStockProvider $provider,
        State $appState,
        Config $config,
        CsvBuilder $csvBuilder,
        ?string $name = null
    ) {
        $this->digestSender = $digestSender;
        $this->provider = $provider;
        $this->appState = $appState;
        $this->config = $config;
        $this->csvBuilder = $csvBuilder;
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('mconnect:lowstock:send')
            ->setDescription('Send the low stock digest email now, or list the low stock items with --dry-run.')
            ->addOption(self::OPTION_DRY_RUN, null, InputOption::VALUE_NONE, 'List the items, send nothing')
            ->addOption(self::OPTION_LIMIT, null, InputOption::VALUE_REQUIRED, 'Rows to print with --dry-run', '50');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->appState->getAreaCode();
        } catch (\Throwable $e) {
            $this->appState->setAreaCode(Area::AREA_ADMINHTML);
        }

        if ($input->getOption(self::OPTION_DRY_RUN)) {
            return $this->dryRun($output, max(1, (int)$input->getOption(self::OPTION_LIMIT)));
        }

        if (!$this->config->isEnabled()) {
            $output->writeln('<error>Low Stock Digest is disabled. Enable it in Stores > Configuration > '
                . 'M-Connect Media > Low Stock Digest, or use --dry-run.</error>');
            return Cli::RETURN_FAILURE;
        }

        $result = $this->digestSender->send();
        if ($result['status'] === DigestSender::STATUS_ERROR) {
            $output->writeln('<error>' . $result['message'] . '</error>');
            return Cli::RETURN_FAILURE;
        }
        $output->writeln('<info>' . $result['message'] . '</info>');
        return Cli::RETURN_SUCCESS;
    }

    private function dryRun(OutputInterface $output, int $limit): int
    {
        $provider = $this->provider;
        $isMsi = $provider->getMode() === Config::MODE_MSI;
        $total = $provider->count();

        $output->writeln(sprintf(
            'Stock data: %s%s. Default Notify for Quantity Below: %s',
            $isMsi ? 'MSI source items' : 'legacy stock items',
            $provider->isMsiFallback() ? ' (MSI selected but not installed)' : '',
            $this->csvBuilder->formatQty($provider->getNotifyQtyDefault())
        ));

        if ($total > 0) {
            $table = new Table($output);
            $headers = ['SKU', 'Product'];
            if ($isMsi) {
                $headers[] = 'Source';
            }
            $table->setHeaders(array_merge($headers, ['Qty', 'Notify Below', 'Stock', 'Status']));
            foreach ($provider->getItems($limit) as $row) {
                $line = [$row['sku'], mb_substr((string)$row['name'], 0, 50)];
                if ($isMsi) {
                    $line[] = $row['source_code'];
                }
                $line[] = $this->csvBuilder->formatQty((float)$row['qty']);
                $line[] = $this->csvBuilder->formatQty((float)$row['notify_qty']);
                $line[] = $row['is_in_stock'] ? 'In Stock' : 'Out of Stock';
                $line[] = $row['is_enabled'] ? 'Enabled' : 'Disabled';
                $table->addRow($line);
            }
            $table->render();
        }

        $output->writeln(sprintf(
            'Low stock items: %d%s. Dry run: no email sent.',
            $total,
            $total > $limit ? sprintf(' (showing %d)', $limit) : ''
        ));
        return Cli::RETURN_SUCCESS;
    }
}
