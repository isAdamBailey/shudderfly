<?php

namespace Tests\Feature;

use App\Jobs\GenerateCollagePdf;
use App\Mail\CollagePdfMail;
use App\Models\Collage;
use App\Models\User;
use Error;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class GenerateCollagePdfTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Collage $collage;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo('admin');
        $this->collage = Collage::factory()->create();
    }

    public function test_running_out_of_tries_emails_admins_and_cleans_up_what_a_killed_worker_left(): void
    {
        $tempDir = storage_path("app/temp/collage-{$this->collage->id}");
        @mkdir($tempDir, 0755, true);
        touch("{$tempDir}/picture.jpg");
        touch("{$tempDir}/.partial");

        (new GenerateCollagePdf($this->collage))->failed(new RuntimeException('has timed out'));

        $this->assertDirectoryDoesNotExist($tempDir);
        Mail::assertSentCount(1);
        Mail::assertSent(CollagePdfMail::class, fn ($mail) => $mail->hasTo($this->admin->email)
            && str_contains($mail->errorMessage, 'has timed out'));
    }

    public function test_a_php_error_is_thrown_to_be_retried_and_sends_no_email_yet(): void
    {
        $this->collage->setRelation('pages', new class extends Collection
        {
            public function chunk($size, $preserveKeys = true)
            {
                throw new Error('boom');
            }
        });

        try {
            (new GenerateCollagePdf($this->collage))->handle();
            $this->fail('The error was swallowed');
        } catch (Error $error) {
            $this->assertSame('boom', $error->getMessage());
        }

        Mail::assertNothingSent();
    }

    public function test_a_mail_error_does_not_fail_the_job(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('mail is down'));

        (new GenerateCollagePdf($this->collage))->handle();
    }

    public function test_a_collage_with_no_pictures_emails_why(): void
    {
        (new GenerateCollagePdf($this->collage))->handle();

        Mail::assertSentCount(1);
        Mail::assertSent(CollagePdfMail::class, fn ($mail) => $mail->errorMessage === 'No images were available to generate the PDF');
    }
}
