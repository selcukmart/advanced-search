<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http;

use MartCode\AdvancedSearch\Criteria\Criteria;
use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Query\QueryAdapterInterface;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\Schema\SearchSchemaRegistry;
use MartCode\AdvancedSearch\SavedSearch\SavedSearchStoreInterface;
use MartCode\AdvancedSearch\State\SearchStateStoreInterface;
use MartCode\AdvancedSearch\State\ViewerProviderInterface;
use MartCode\AdvancedSearch\View\ViewFactory;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Assembles a Search for one request.
 *
 * The request flow, and the reason each step exists:
 *
 *   POST s[...]          run it, store it, redirect to a token URL
 *                        so a refresh does not re-submit and the URL is
 *                        something an operator can send to a colleague
 *   POST reset           forget it, redirect to the bare path
 *   GET  ?search_query=  restore it, then let sort and grouping from the
 *                        current URL override - a sort link must change the
 *                        sort without dropping the filters
 *   GET  anything else   read deep links (?durum=1) and nothing more
 */
final class SearchFactory
{
    public const RESET_PARAM = 'mas_reset';

    public function __construct(
        private readonly SearchSchemaRegistry $schemas,
        private readonly CriteriaFactory $criteria,
        private readonly SearchStateStoreInterface $store,
        private readonly QueryAdapterInterface $adapter,
        private readonly ViewFactory $views,
        private readonly string $tokenParam = 'search_query',
        private readonly ?SavedSearchStoreInterface $saved = null,
        private readonly ?ViewerProviderInterface $viewer = null,
    ) {
    }

    public function create(string $schemaClass, Request $request): Search
    {
        $schema = $this->schemas->get($schemaClass);

        if ($this->isReset($request)) {
            $this->store->clear($schema->id);

            return $this->search($schema, new Criteria(), $request, $this->redirectTo($request, []));
        }

        if ($request->isMethod('POST')) {
            return $this->fromSubmission($schema, $request);
        }

        return $this->fromUrl($schema, $request);
    }

    private function fromSubmission(SearchSchema $schema, Request $request): Search
    {
        $criteria = $this->criteria->fromRequest($schema, $request);
        $token = $this->store->save($schema->id, $this->criteria->toArray($criteria));

        /*
         * A stateless store has no token to redirect to, so the submission is
         * answered in place. That is the documented trade: no shareable URL,
         * and a refresh re-asks.
         */
        if ($token === '') {
            return $this->search($schema, $criteria, $request);
        }

        return $this->search(
            $schema,
            $criteria,
            $request,
            $this->redirectTo($request, [$this->tokenParam => $token]),
            $token,
        );
    }

    private function fromUrl(SearchSchema $schema, Request $request): Search
    {
        $token = (string)$request->query->get($this->tokenParam, '');
        $stored = $token === '' ? null : $this->store->load($schema->id, $token);

        /*
         * A saved search is a token that does not expire.
         *
         * The session store answers first because a search someone is running
         * right now should win over one of the same name they kept; only when
         * it has nothing does the kept one answer. That ordering also means a
         * saved search costs no query at all on the ordinary path.
         */
        if ($stored === null && $token !== '' && $this->saved !== null) {
            $stored = $this->saved->find($schema->id, $token)?->criteria;
        }

        if ($stored === null) {
            // An expired or foreign token is not an error: the page opens
            // unfiltered. Failing here would turn a stale bookmark into a 500.
            return $this->search($schema, $this->criteria->fromRequest($schema, $request), $request);
        }

        $criteria = $this->criteria->withRequestAxes(
            $schema,
            $this->criteria->fromArray($schema, $stored),
            $request
        );

        return $this->search($schema, $criteria, $request, null, $token);
    }

    private function isReset(Request $request): bool
    {
        return $request->request->has(self::RESET_PARAM) || $request->query->has(self::RESET_PARAM);
    }

    /**
     * The redirect keeps the page's own query parameters (?tip=1) and drops
     * everything belonging to the previous search.
     *
     * @param array<string, string> $extra
     */
    private function redirectTo(Request $request, array $extra): RedirectResponse
    {
        $params = $request->query->all();
        unset($params[$this->tokenParam], $params[self::RESET_PARAM]);

        $params = array_merge($params, $extra);
        $query = http_build_query($params);

        return new RedirectResponse($request->getPathInfo() . ($query === '' ? '' : '?' . $query));
    }

    private function search(
        SearchSchema $schema,
        Criteria $criteria,
        Request $request,
        ?RedirectResponse $redirect = null,
        string $token = '',
    ): Search {
        return new Search($schema, $criteria, $redirect, $this->adapter, $this->views, $request, $token);
    }
}
