<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http;

use MartCode\AdvancedSearch\Criteria\Criteria;
use MartCode\AdvancedSearch\Query\QueryAdapterInterface;
use MartCode\AdvancedSearch\Query\QueryMode;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\View\SearchView;
use MartCode\AdvancedSearch\View\ViewFactory;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * One screen's search, ready to use.
 *
 * A controller asks the factory for this, hands back the redirect if there is
 * one, applies it to a query builder and renders its view. Three lines, and
 * none of them know how any of it works.
 */
final class Search
{
    public function __construct(
        private readonly SearchSchema $schema,
        private readonly Criteria $criteria,
        private readonly ?RedirectResponse $redirect,
        private readonly QueryAdapterInterface $adapter,
        private readonly ViewFactory $views,
        private readonly Request $request,
        private readonly string $token = '',
    ) {
    }

    public function getSchema(): SearchSchema
    {
        return $this->schema;
    }

    public function getCriteria(): Criteria
    {
        return $this->criteria;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function isActive(): bool
    {
        return !$this->criteria->isEmpty();
    }

    /**
     * The POST-redirect-GET hop, or null when there is nothing to redirect.
     *
     * Without it a refresh re-submits the search, and the URL never becomes
     * something anyone can share or bookmark.
     */
    public function getRedirectResponse(): ?RedirectResponse
    {
        return $this->redirect;
    }

    public function apply(object $queryBuilder, QueryMode $mode = QueryMode::LIST): void
    {
        $this->adapter->apply($queryBuilder, $this->schema, $this->criteria, $mode);
    }

    public function createView(): SearchView
    {
        return $this->views->create($this->schema, $this->criteria, $this->request, $this->token);
    }
}
