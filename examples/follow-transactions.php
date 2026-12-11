<?php

// Prints new transactions of the app provider party as they happen, against a running LocalNet:
//   php examples/follow-transactions.php
// Run examples/licensing-demo.php in another terminal to see some. Stop with Ctrl+C.
// The last offset is kept in a file, so a restart continues where it stopped.

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use RantaiLabs\Canton\LedgerClient;
use RantaiLabs\Canton\SharedSecretToken;

$token = SharedSecretToken::create('ledger-api-user', 'https://canton.network.global', 'unsafe');
$ledger = new LedgerClient('http://localhost:3975', $token);
$party = $ledger->authenticatedUser()['primaryParty'];

$offsetFile = sys_get_temp_dir() . '/canton-php-follow.offset';
// first run: start at the ledger end, i.e. only show what happens from now on
$offset = is_file($offsetFile) ? (int) file_get_contents($offsetFile) : $ledger->ledgerEnd();
echo "Following $party from offset $offset\n";

while (true) {
    $page = $ledger->transactions($party, $offset);

    foreach ($page['transactions'] as $tx) {
        foreach ($tx['events'] as $event) {
            $type = array_key_first($event);
            $template = substr(strrchr($event[$type]['templateId'], ':') ?: '', 1);
            echo "offset {$tx['offset']}: $type $template " . substr($event[$type]['contractId'], 0, 16) . "...\n";
        }
    }

    if ($page['offset'] === $offset) {
        sleep(1); // nothing new yet
        continue;
    }
    $offset = $page['offset'];
    file_put_contents($offsetFile, (string) $offset);
}
