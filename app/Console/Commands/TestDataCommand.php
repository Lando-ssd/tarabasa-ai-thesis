<?php

namespace App\Console\Commands;

use App\Services\TestDataService;
use App\Support\PinRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Test data for rehearsals and the demo. On a practice copy:  php artisan testdata load   (and  php artisan testdata remove)
 * It writes the accounts, password and PIN to storage/app/private/test-accounts.txt, which git ignores.
 *
 * On the live site nothing happens unless TEST_DATA is set to "load" or "remove" in the hosting settings; loading also needs
 * TEST_DATA_PASSWORD and TEST_DATA_PIN, which are never printed or saved. docker/entrypoint.sh runs this at every start.
 */
class TestDataCommand extends Command
{
    protected $signature = 'testdata {action=sync : load, remove, list, or sync (do what TEST_DATA says)}';

    protected $description = 'Load or remove the made-up test accounts, classes, children and sample readings';

    public function handle(TestDataService $data): int
    {
        $action = (string) $this->argument('action');
        if ($action === 'sync') {
            $action = strtolower(trim((string) config('test_data.action')));
        }

        if ($action === 'remove') {
            $this->info('Test data removed: '.$data->remove().' test accounts, with their children and classes.');

            return self::SUCCESS;
        }

        if ($action === 'list') {
            $this->line($data->sheet());

            return self::SUCCESS;
        }

        if ($action !== 'load') {
            $this->line('Test data: nothing to do (TEST_DATA is not "load" or "remove").');

            return self::SUCCESS;
        }

        $live = app()->environment('production');
        $password = (string) config('test_data.password');
        $pin = (string) config('test_data.pin');

        // Made up ones would differ from those of the accounts already there, so adding to them needs the same settings again.
        if (! $live && ($password === '' || $pin === '') && $data->loaded() && $data->missingMore() !== []) {
            $this->error('More test data is waiting. Set TEST_DATA_PASSWORD and TEST_DATA_PIN to the ones already in use, then run this again.');

            return self::FAILURE;
        }

        // A practice copy may leave them out: strong ones are made up and written to the sheet. The live site never does that.
        if (! $live) {
            $password = $password !== '' ? $password : 'Test-'.Str::password(10, true, true, false);
            $pin = $pin !== '' ? $pin : PinRules::generate();
        }

        if ($why = $data->refusal($password, $pin)) {
            $this->error('Test data was NOT loaded. '.$why);

            return self::FAILURE;
        }

        if (! $data->load($password, $pin)) {
            $this->line('Test data is already there, so no account was changed.');
            $this->paths($data);

            return self::SUCCESS;
        }

        $this->paths($data);

        if ($live) {
            $this->line($data->sheet());
        } else {
            Storage::disk('local')->put('test-accounts.txt', $data->sheet($password, $pin));
            $this->info('The accounts, password and PIN are in '.Storage::disk('local')->path('test-accounts.txt'));
        }

        $this->info('Test data loaded.');

        return self::SUCCESS;
    }

    private function paths(TestDataService $data): void
    {
        if (($waiting = $data->fillPaths()) > 0) {
            $this->warn("The recommendation service did not answer, so {$waiting} children have no learning path yet. Wake it, then run this again.");
        }
    }
}
