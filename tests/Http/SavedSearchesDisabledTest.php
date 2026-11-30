<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Http;

use MartCode\AdvancedSearch\Controller\SavedSearchController;
use MartCode\AdvancedSearch\Http\SavedSearchWriter;
use MartCode\AdvancedSearch\Http\WriteGuardInterface;
use MartCode\AdvancedSearch\State\SearchStateStoreInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Saved searches switched off (the default): the container passes a null store. The writer must accept it
 * and the endpoints must answer 404 instead of failing on a null (before 0.17.2: lint:container error and a
 * 500 if a saved-search route was called).
 */
final class SavedSearchesDisabledTest extends TestCase
{
    private function writer(): SavedSearchWriter
    {
        $state = $this->createMock(SearchStateStoreInterface::class);
        $state->method('load')->willReturn(['name' => 'x']);

        return new SavedSearchWriter($state, null);
    }

    public function testTheWriterAcceptsANullStoreAndDoesNothing(): void
    {
        $writer = $this->writer();

        self::assertFalse($writer->isEnabled());
        self::assertNull($writer->keep('students', 'list', 'abc123', 'Mine'));
        self::assertFalse($writer->forget('students', 'abc123'));
    }

    public function testTheEndpointsAnswerNotFoundEvenForAnAllowedRequest(): void
    {
        $guard = $this->createMock(WriteGuardInterface::class);
        $guard->method('allows')->willReturn(true);
        $controller = new SavedSearchController($this->writer(), $guard);

        $save = $controller->save(Request::create('/', 'POST', ['schema' => 'students', 'scope' => 'list', 'token' => 'abc123', 'title' => 'Mine']));
        $delete = $controller->delete(Request::create('/', 'POST', ['schema' => 'students', 'token' => 'abc123']));

        self::assertSame(404, $save->getStatusCode());
        self::assertSame(404, $delete->getStatusCode());
        self::assertStringContainsString('not enabled', (string)$save->getContent());
    }
}
