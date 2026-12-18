<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests must never reach a real mail server (SMTP credentials in a
        // local .env would otherwise deliver, and bounce, real messages).
        // This also catches a custom phpunit file that forgot MAIL_MAILER.
        if (! in_array(config('mail.default'), ['array', 'log', 'null'], true)) {
            throw new \RuntimeException(
                'Refusing to run: mail.default is "'.config('mail.default')
                .'". Set MAIL_MAILER=array (force) in the phpunit configuration.'
            );
        }
    }
}
