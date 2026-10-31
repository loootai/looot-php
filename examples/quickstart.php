<?php

// Find a work email with job:people.email.find. Paid: checks the balance first.
// Run: LOOOT_TOKEN=... php examples/quickstart.php

require __DIR__ . '/../vendor/autoload.php';

$looot = new Looot\Looot(agent: 'looot-php example');

$balance = $looot->balance();
if ($balance->available < 0.05) {
    exit('Add credit first: ' . $balance->topUpLink?->url() . "\n");
}

$run = $looot->runJob('people.email.find', ['first_name' => 'Jane', 'last_name' => 'Doe', 'domain' => 'example.com'], fallback: true, wait: 20);

echo "status={$run->status} outcome={$run->outcome} cost={$run->actualCost}\n";
if ($run->isFailed()) {
    echo "{$run->error?->code}: {$run->error?->retryHint}\n";
} else {
    echo json_encode($run->normalized['fields'] ?? $run->result, JSON_PRETTY_PRINT), "\n";
}
