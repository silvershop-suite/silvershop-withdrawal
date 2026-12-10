<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Stub;

use SilverStripe\Dev\TestOnly;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * A mail server that is down.
 */
class FailingMailer implements MailerInterface, TestOnly
{
    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        throw new TransportException('The mail server is down');
    }
}
