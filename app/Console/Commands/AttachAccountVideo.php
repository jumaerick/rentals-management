<?php

namespace App\Console\Commands;

use App\Models\Account;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;

class AttachAccountVideo extends Command
{
    protected $signature = 'account:attach-video
                            {file : Path to an .mp4 file on this machine}
                            {--account= : Account id (omit to create a new demo account)}
                            {--name=Demo Account : Name used when creating a new account}';

    protected $description = 'Copy a video onto the public disk and attach it to an account';

    public function handle(): int
    {
        $file = $this->argument('file');

        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $account = $this->option('account')
            ? Account::findOrFail($this->option('account'))
            : Account::create(['name' => $this->option('name')]);

        if ($account->video_path) {
            Storage::disk('public')->delete($account->video_path);
        }

        $path = Storage::disk('public')->putFile('videos', new File($file));
        $account->update(['video_path' => $path]);

        $this->info("Attached {$path} to account #{$account->id} ({$account->name}).");
        $this->line('Watch page: '.route('accounts.watch', $account));

        return self::SUCCESS;
    }
}
