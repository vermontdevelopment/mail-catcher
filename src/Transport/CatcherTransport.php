<?php

namespace VermontDevelopment\MailCatcher\Transport;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Throwable;
use VermontDevelopment\MailCatcher\Models\CaughtMail;

/**
 * Stores the message to DB + disk instead of delivering it.
 */
class CatcherTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        // Rendering first also assigns Content-IDs to inline attachments
        $raw = $message->toString();
        $originalMessage = $message->getOriginalMessage();

        $caughtMail = new CaughtMail([
            'uuid' => (string) Str::uuid(),
            'message_id' => $originalMessage instanceof Message ? $this->limitLength($message->getMessageId(), 255) : null,
            'size' => strlen($raw),
        ]);

        $disk = CaughtMail::disk();

        try {
            $this->store($disk, $caughtMail->rawPath(), $raw);

            if ($originalMessage instanceof Email) {
                $caughtMail->fill($this->emailAttributes($originalMessage));
                $caughtMail->attachments = $this->storeAttachments($disk, $caughtMail, $originalMessage);
            } else {
                $caughtMail->fill($this->envelopeAttributes($message->getEnvelope()));
            }

            $caughtMail->save();
        } catch (Throwable $exception) {
            // Clean up partial files and let the failure bubble up (failed job)
            $disk->deleteDirectory($caughtMail->directoryPath());

            throw $exception;
        }
    }

    public function __toString(): string
    {
        return 'catcher';
    }

    private function emailAttributes(Email $email): array
    {
        return [
            'subject' => $this->limitLength($email->getSubject(), 998),
            'from_addresses' => $this->addresses($email->getFrom()),
            'to_addresses' => $this->addresses($email->getTo()),
            'cc_addresses' => $this->addresses($email->getCc()),
            // Bcc is not written to the raw message headers, DB is the only place it is kept
            'bcc_addresses' => $this->addresses($email->getBcc()),
            'reply_to_addresses' => $this->addresses($email->getReplyTo()),
            'html_body' => $this->bodyToString($email->getHtmlBody()),
            'text_body' => $this->bodyToString($email->getTextBody()),
        ];
    }

    private function envelopeAttributes(Envelope $envelope): array
    {
        return [
            'from_addresses' => $this->addresses([$envelope->getSender()]),
            'to_addresses' => $this->addresses($envelope->getRecipients()),
        ];
    }

    private function storeAttachments(Filesystem $disk, CaughtMail $caughtMail, Email $email): array
    {
        $attachments = [];

        foreach (array_values($email->getAttachments()) as $index => $part) {
            $content = $part->getBody();
            $this->store($disk, $caughtMail->attachmentPath($index), $content);

            $headers = $part->getPreparedHeaders();

            $attachments[] = [
                'index' => $index,
                'fileName' => $headers->getHeaderParameter('Content-Disposition', 'filename') ?? 'attachment-'.$index,
                'contentType' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'size' => strlen($content),
                'contentId' => $part->hasContentId() ? $part->getContentId() : null,
                'isInline' => $headers->getHeaderBody('Content-Disposition') === 'inline',
            ];
        }

        return $attachments;
    }

    /**
     * @param Address[] $addresses
     */
    private function addresses(array $addresses): array
    {
        return array_map(fn (Address $address) => [
            'address' => $address->getAddress(),
            'name' => $address->getName(),
        ], $addresses);
    }

    /**
     * @param resource|string|null $body
     */
    private function bodyToString($body): ?string
    {
        if (is_resource($body)) {
            rewind($body);

            return stream_get_contents($body);
        }

        return $body;
    }

    private function limitLength(?string $value, int $maxLength): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $maxLength);
    }

    private function store(Filesystem $disk, string $path, string $content): void
    {
        if ($disk->put($path, $content) === false) {
            throw new RuntimeException("Mail catcher could not write [{$path}] to disk [".config('mail-catcher.disk').'].');
        }
    }
}
