<?php

namespace VermontDevelopment\MailCatcher\Tests\Fixtures;

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Records any delivery attempt through a real transport.
 */
class SpyTransport extends AbstractTransport
{
    public static int $sentCount = 0;

    protected function doSend(SentMessage $message): void
    {
        static::$sentCount++;
    }

    public function __toString(): string
    {
        return 'spy';
    }
}
