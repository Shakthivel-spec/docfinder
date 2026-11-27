<?php

namespace App\Console\Commands;

use App\Casts\EncryptedText;
use App\Models\ChatMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EncryptExistingChat extends Command
{
    protected $signature = 'chat:encrypt-existing';

    protected $description = 'Encrypt chat messages that were stored before encryption at rest was enabled (safe to run again)';

    public function handle(): int
    {
        $done = 0;
        DB::table('chat_messages')->where('body', 'not like', EncryptedText::PREFIX.'%')->orderBy('id')->chunkById(200, function ($rows) use (&$done) {
            foreach ($rows as $row) {
                // Setting through the model applies the cast; updating the raw column avoids touching anything else.
                $encrypted = (new ChatMessage)->setAttribute('body', $row->body)->getAttributes()['body'];
                DB::table('chat_messages')->where('id', $row->id)->update(['body' => $encrypted]);
                $done++;
            }
        });

        $this->info("Encrypted {$done} message(s).");

        return self::SUCCESS;
    }
}
