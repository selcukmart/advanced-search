<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Controller;

use MartCode\AdvancedSearch\Http\SavedSearchWriter;
use MartCode\AdvancedSearch\Http\WriteGuardInterface;
use MartCode\AdvancedSearch\SavedSearch\SavedSearch;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeping and forgetting searches.
 *
 * The routes are NOT imported automatically. An application that wants these
 * endpoints imports them, and has to supply a WriteGuardInterface to get
 * anything but 403 - see DenyAllWriteGuard for why that is the default.
 *
 * JSON in, JSON out: the panel is driven by the bundle's own script, and a
 * redirect would lose whichever page of results the operator was on.
 */
final class SavedSearchController
{
    public function __construct(
        private readonly SavedSearchWriter $writer,
        private readonly WriteGuardInterface $guard,
    ) {
    }

    public function save(Request $request): JsonResponse
    {
        if (!$this->writer->isEnabled()) {
            return $this->unavailable();
        }
        if (!$this->guard->allows($request)) {
            return $this->refused();
        }

        $schemaId = trim((string)$request->request->get('schema', ''));
        $scope = trim((string)$request->request->get('scope', ''));
        $token = trim((string)$request->request->get('token', ''));
        $title = trim((string)$request->request->get('title', ''));
        $type = $request->request->get('type') === SavedSearch::GROUPING
            ? SavedSearch::GROUPING
            : SavedSearch::SEARCH;

        if ($schemaId === '' || $scope === '' || $token === '' || $title === '') {
            return new JsonResponse(
                ['ok' => false, 'error' => 'schema, scope, token and title are all required.'],
                Response::HTTP_BAD_REQUEST
            );
        }

        $saved = $this->writer->keep($schemaId, $scope, $token, mb_substr($title, 0, 191), $type);

        if ($saved === null) {
            // The token expired between opening the panel and pressing save.
            // Saying so beats saving an empty search under a good name.
            return new JsonResponse(
                ['ok' => false, 'error' => 'There is nothing behind that token any more; run the search again.'],
                Response::HTTP_CONFLICT
            );
        }

        return new JsonResponse(['ok' => true, 'token' => $saved->token, 'title' => $saved->title]);
    }

    public function delete(Request $request): JsonResponse
    {
        if (!$this->writer->isEnabled()) {
            return $this->unavailable();
        }
        if (!$this->guard->allows($request)) {
            return $this->refused();
        }

        $removed = $this->writer->forget(
            trim((string)$request->request->get('schema', '')),
            trim((string)$request->request->get('token', ''))
        );

        // Not found and not yours give the same answer on purpose: otherwise
        // this endpoint tells you which tokens exist.
        return new JsonResponse(['ok' => $removed]);
    }

    /** Saved searches are switched off in this application: the endpoints exist but do nothing. */
    private function unavailable(): JsonResponse
    {
        return new JsonResponse(
            ['ok' => false, 'error' => 'Saved searches are not enabled.'],
            Response::HTTP_NOT_FOUND
        );
    }

    private function refused(): JsonResponse
    {
        return new JsonResponse(
            ['ok' => false, 'error' => 'Refused. No write guard is configured, or its check did not pass.'],
            Response::HTTP_FORBIDDEN
        );
    }
}
