<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\DefaultMail;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Description('Send test email to given ')]
#[Signature('app:test-send-mail {email} {--queue=sync : Type of queue. Default is sync.}')]
class TestSendMail extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $mail = (new DefaultMail('Test E-mail', 'Hello World'));
        $email = $this->argument('email');
        $name = str($this->argument('email'))->before('@')->title()->toString();

        if ($this->option('queue')) {
            $mail->onQueue($this->option('queue'));
        }

        Mail::to($email, $name)->send($mail);

        return self::SUCCESS;
    }
}
