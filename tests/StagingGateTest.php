<?php

namespace VermontDevelopment\MailCatcher\Tests;

class StagingGateTest extends TestCase
{
    protected string $environment = 'staging';

    public function testDefaultGateDeniesUsersOutsideLocal(): void
    {
        $this->actingAsUser();

        $this->get('/mail-catcher')->assertForbidden();
    }
}
