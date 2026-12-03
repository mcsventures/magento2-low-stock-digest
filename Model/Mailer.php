<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Model;

use Magento\Framework\App\Area;
use Magento\Framework\Mail\AddressConverter;
use Magento\Framework\Mail\EmailMessageInterfaceFactory;
use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePartInterfaceFactory;
use Magento\Framework\Mail\Template\FactoryInterface as TemplateFactory;
use Magento\Framework\Mail\Template\SenderResolverInterface;
use Magento\Framework\Mail\TransportInterfaceFactory;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

/**
 * Sends one HTML email with an optional CSV attachment.
 *
 * TransportBuilder has no attachment method, so the message is put together with the same
 * framework factories TransportBuilder uses, and sent through TransportInterface, so the core
 * "Disable Email Communications" plugin and SMTP modules that hook the transport still apply.
 *
 * Magento 2.4.8+ (Symfony Mailer): MimeMessage keeps only the first text part, so the
 * attachment is added to the Symfony message body. Earlier 2.4 releases (Laminas) accept
 * the attachment as a second MIME part.
 */
class Mailer
{
    /** @var TemplateFactory */
    private $templateFactory;

    /** @var SenderResolverInterface */
    private $senderResolver;

    /** @var AddressConverter */
    private $addressConverter;

    /** @var EmailMessageInterfaceFactory */
    private $emailMessageFactory;

    /** @var MimeMessageInterfaceFactory */
    private $mimeMessageFactory;

    /** @var MimePartInterfaceFactory */
    private $mimePartFactory;

    /** @var TransportInterfaceFactory */
    private $transportFactory;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        TemplateFactory $templateFactory,
        SenderResolverInterface $senderResolver,
        AddressConverter $addressConverter,
        EmailMessageInterfaceFactory $emailMessageFactory,
        MimeMessageInterfaceFactory $mimeMessageFactory,
        MimePartInterfaceFactory $mimePartFactory,
        TransportInterfaceFactory $transportFactory,
        LoggerInterface $logger
    ) {
        $this->templateFactory = $templateFactory;
        $this->senderResolver = $senderResolver;
        $this->addressConverter = $addressConverter;
        $this->emailMessageFactory = $emailMessageFactory;
        $this->mimeMessageFactory = $mimeMessageFactory;
        $this->mimePartFactory = $mimePartFactory;
        $this->transportFactory = $transportFactory;
        $this->logger = $logger;
    }

    /**
     * @param string $templateId
     * @param array<string, string> $vars
     * @param string[] $recipients
     * @param string $senderIdentity
     * @param string|null $csv
     * @param string $fileName
     * @return void
     * @throws \Throwable when the email cannot be built or sent
     */
    public function send(
        string $templateId,
        array $vars,
        array $recipients,
        string $senderIdentity,
        ?string $csv = null,
        string $fileName = 'low-stock.csv'
    ): void {
        $template = $this->templateFactory->get($templateId)
            ->setVars($vars)
            ->setOptions(['area' => Area::AREA_ADMINHTML, 'store' => Store::DEFAULT_STORE_ID]);
        $html = (string)$template->processTemplate();
        $subject = html_entity_decode((string)$template->getSubject(), ENT_QUOTES);

        $sender = $this->senderResolver->resolve($senderIdentity, Store::DEFAULT_STORE_ID);
        $from = [$this->addressConverter->convert((string)$sender['email'], (string)$sender['name'])];
        $to = [];
        foreach ($recipients as $email) {
            $to[] = $this->addressConverter->convert($email);
        }

        $symfonyMail = method_exists(\Magento\Framework\Mail\EmailMessage::class, 'getSymfonyMessage');

        $htmlPart = $this->mimePartFactory->create(['content' => $html, 'type' => MimeInterface::TYPE_HTML]);
        $parts = [$htmlPart];
        if ($csv !== null && !$symfonyMail) {
            try {
                $parts[] = $this->mimePartFactory->create([
                    'content' => $csv,
                    'type' => 'text/csv',
                    'fileName' => $fileName,
                    'disposition' => MimeInterface::DISPOSITION_ATTACHMENT,
                    'encoding' => MimeInterface::ENCODING_BASE64,
                ]);
            } catch (\Throwable $e) {
                $this->logger->error('CSV attachment skipped: ' . $e->getMessage());
            }
        }

        $message = $this->emailMessageFactory->create([
            'body' => $this->mimeMessageFactory->create(['parts' => $parts]),
            'to' => $to,
            'from' => $from,
            'subject' => $subject,
            'encoding' => 'utf-8',
        ]);

        if ($csv !== null && $symfonyMail && method_exists($message, 'getSymfonyMessage')) {
            try {
                $message->getSymfonyMessage()->setBody(
                    new \Symfony\Component\Mime\Part\Multipart\MixedPart(
                        new \Symfony\Component\Mime\Part\TextPart($html, 'utf-8', 'html'),
                        new \Symfony\Component\Mime\Part\DataPart($csv, $fileName, 'text/csv')
                    )
                );
            } catch (\Throwable $e) {
                $this->logger->error('CSV attachment skipped: ' . $e->getMessage());
            }
        }

        $this->transportFactory->create(['message' => $message])->sendMessage();
    }
}
