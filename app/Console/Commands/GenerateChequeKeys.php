<?php

namespace App\Console\Commands;

use App\Services\SignatureService;
use Illuminate\Console\Command;

class GenerateChequeKeys extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cheque:generate-keys {--force : Overwrite existing keys}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate RSA key pair for digital cheque signatures';

    /**
     * Execute the console command.
     */
    public function handle(SignatureService $signatureService): int
    {
        $privateKeyPath = storage_path('app/keys/cheque_private.pem');

        if (file_exists($privateKeyPath) && !$this->option('force')) {
            $this->error('Keys already exist. Use --force to overwrite.');
            return Command::FAILURE;
        }

        try {
            $signatureService->generateKeyPair();

            $this->info('✓ RSA key pair generated successfully.');
            $this->info('  Private key: storage/app/keys/cheque_private.pem');
            $this->info('  Public key:  storage/app/keys/cheque_public.pem');
            $this->newLine();
            $this->warn('⚠ IMPORTANT: Add storage/app/keys/ to your .gitignore!');

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Key generation failed: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
