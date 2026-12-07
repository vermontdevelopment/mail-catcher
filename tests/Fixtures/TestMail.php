<?php

namespace VermontDevelopment\MailCatcher\Tests\Fixtures;

use Illuminate\Mail\Mailable;

class TestMail extends Mailable
{
    public function build()
    {
        return $this->from('noreply@vermont.test', 'Vermont Stage')
            ->replyTo('support@vermont.test')
            ->subject('Objednávka č. 123')
            ->view('mail-catcher-test-html')
            ->text('mail-catcher-test-text')
            ->attachData('%PDF-1.4 fake pdf', 'faktúra 01/2026.pdf', ['mime' => 'application/pdf']);
    }
}
