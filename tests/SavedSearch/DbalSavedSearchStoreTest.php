<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\SavedSearch;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use MartCode\AdvancedSearch\SavedSearch\DbalSavedSearchStore;
use MartCode\AdvancedSearch\SavedSearch\SavedSearch;
use PHPUnit\Framework\TestCase;

final class DbalSavedSearchStoreTest extends TestCase
{
    private Connection $connection;
    private DbalSavedSearchStore $store;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->store = new DbalSavedSearchStore($this->connection, 'mas_saved_search');
        $this->store->install();
    }

    private function search(string $token, array $over = []): SavedSearch
    {
        return new SavedSearch(
            token: $token,
            schemaId: $over['schemaId'] ?? 'duplicates',
            scope: $over['scope'] ?? 'duplicate_registration_listing',
            title: $over['title'] ?? 'Voleybol çiftleri',
            criteria: $over['criteria'] ?? ['filters' => ['brans' => '368']],
            type: $over['type'] ?? SavedSearch::SEARCH,
            ownerId: $over['ownerId'] ?? null,
            position: $over['position'] ?? 5000,
        );
    }

    public function testInstallIsIdempotent(): void
    {
        // The command is meant to be safe to run on every deploy.
        self::assertFalse($this->store->install());
    }

    public function testASavedSearchSurvivesTheRoundTrip(): void
    {
        $this->store->save($this->search('abc'));
        $found = $this->store->find('duplicates', 'abc');

        self::assertNotNull($found);
        self::assertSame('Voleybol çiftleri', $found->title);
        self::assertSame(['filters' => ['brans' => '368']], $found->criteria);
    }

    public function testCriteriaAreStoredReadable(): void
    {
        // Someone reading the row should be able to tell what the profile does
        // without running it - and Turkish must not arrive as escape soup.
        $this->store->save($this->search('abc', ['title' => 'Şube kırılımı']));
        $raw = (string)$this->connection->fetchOne('SELECT criteria FROM mas_saved_search WHERE token = ?', ['abc']);

        self::assertStringContainsString('brans', $raw);
        self::assertStringNotContainsString('\u', $raw);
    }

    public function testSavingTheSameTokenTwiceReplacesIt(): void
    {
        $this->store->save($this->search('abc'));
        $this->store->save($this->search('abc', ['title' => 'Yeni ad']));

        self::assertSame('Yeni ad', $this->store->find('duplicates', 'abc')?->title);
    }

    public function testListingIsScopedToOneScreenAndOneType(): void
    {
        $this->store->save($this->search('a'));
        $this->store->save($this->search('b', ['type' => SavedSearch::GROUPING]));
        $this->store->save($this->search('c', ['scope' => 'baska_ekran']));

        $searches = $this->store->listFor('duplicates', 'duplicate_registration_listing', SavedSearch::SEARCH, null);

        self::assertCount(1, $searches);
        self::assertSame('a', $searches[0]->token);
    }

    public function testAViewerSeesSharedRowsAndTheirOwn(): void
    {
        $this->store->save($this->search('ortak'));
        $this->store->save($this->search('benim', ['ownerId' => '204019']));
        $this->store->save($this->search('baskasinin', ['ownerId' => '999']));

        $tokens = array_map(
            static fn (SavedSearch $s): string => $s->token,
            $this->store->listFor('duplicates', 'duplicate_registration_listing', SavedSearch::SEARCH, '204019')
        );
        sort($tokens);

        self::assertSame(['benim', 'ortak'], $tokens);
    }

    public function testPositionOrdersTheMenu(): void
    {
        $this->store->save($this->search('sonra', ['position' => 9000, 'title' => 'A']));
        $this->store->save($this->search('once', ['position' => 10, 'title' => 'Z']));

        self::assertSame(
            'once',
            $this->store->listFor('duplicates', 'duplicate_registration_listing', SavedSearch::SEARCH, null)[0]->token
        );
    }

    public function testNobodyDeletesSomeoneElsesSavedSearch(): void
    {
        $this->store->save($this->search('baskasinin', ['ownerId' => '999']));

        self::assertFalse($this->store->delete('duplicates', 'baskasinin', '204019'));
        self::assertNotNull($this->store->find('duplicates', 'baskasinin'));
    }

    public function testASharedSavedSearchCanBeRemovedByAnyone(): void
    {
        // No owner means no user concept in the host application; pretending
        // otherwise would leave rows nobody can ever remove.
        $this->store->save($this->search('ortak'));

        self::assertTrue($this->store->delete('duplicates', 'ortak', '204019'));
    }

    public function testDeletingSomethingThatIsNotThereIsNotAnError(): void
    {
        self::assertFalse($this->store->delete('duplicates', 'yok', null));
    }
}
