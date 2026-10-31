<?php

// Free, no token: list email jobs with their cheapest price per call.
// Run: php examples/browse.php

require __DIR__ . '/../vendor/autoload.php';

$looot = new Looot\Looot('');

foreach ($looot->catalogOverview(topic: 'email')->jobs as $job) {
    printf("%-28s %3d providers  from $%s per call\n", $job->id, $job->providerCount, $job->cheapestPerCall ?? '?');
}
