<?php

declare(strict_types=1);

namespace Looot\Tests;

use Looot\Looot;
use PHPUnit\Framework\Attributes\Group;

/**
 * Calls the free public routes on the real gateway, and search when LOOOT_TOKEN is set.
 * Never a paid route. Run with: composer test:live
 */
#[Group('live')]
final class LiveTest extends \PHPUnit\Framework\TestCase
{
    public function testCatalogOverviewTopic(): void
    {
        $overview = (new Looot(''))->catalogOverview(topic: 'email');
        self::assertNotEmpty($overview->jobs);
        self::assertNotNull($overview->jobs[0]->id);
    }

    public function testPublicCatalogAndItem(): void
    {
        $client = new Looot('');
        $page = $client->publicCatalog(capability: 'people_email_verify', limit: 2);
        self::assertNotEmpty($page->items);
        $id = $page->items[0]->catalogItemId;
        self::assertNotNull($id);
        self::assertSame($id, $client->publicCatalogItem($id)->catalogItemId);
    }

    public function testSearchWhenTokenIsSet(): void
    {
        if (trim((string) getenv('LOOOT_TOKEN')) === '') {
            self::markTestSkipped('LOOOT_TOKEN is not set');
        }
        $result = (new Looot())->search('verify an email', limit: 3);
        self::assertIsArray($result->endpoints);
    }
}
