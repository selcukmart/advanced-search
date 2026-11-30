<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Http;

use Doctrine\DBAL\DriverManager;
use MartCode\AdvancedSearch\Controller\SavedSearchController;
use MartCode\AdvancedSearch\Http\{CsrfWriteGuard, DenyAllWriteGuard, SavedSearchWriter, WriteGuardInterface};
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use MartCode\AdvancedSearch\SavedSearch\{DbalSavedSearchStore, SavedSearch};
use MartCode\AdvancedSearch\State\SessionStore;
use MartCode\AdvancedSearch\State\TokenGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Saving and deleting change rows, so they need forgery protection - and a
 * firewall is not that. A firewall establishes that a request carries a
 * logged-in session; forgery works precisely because the victim's browser
 * attaches that session to a request they never made.
 */
final class WriteGuardTest extends TestCase
{
    private DbalSavedSearchStore $saved;
    private SessionStore $state;
    private RequestStack $stack;
    private Session $session;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->saved = new DbalSavedSearchStore($connection, 'mas_saved_search');
        $this->saved->install();

        $this->stack = new RequestStack();
        // One session across the whole exchange: a token saved while running
        // the search has to still be there when save is pressed.
        $this->session = new Session(new MockArraySessionStorage());
        $this->state = new SessionStore($this->stack, new TokenGenerator());
    }

    private function request(array $body = []): Request
    {
        $request = Request::create('/_search/saved/save', 'POST', $body);
        $request->setSession($this->session);
        $this->stack->push($request);

        return $request;
    }

    private function controller(WriteGuardInterface $guard): SavedSearchController
    {
        return new SavedSearchController(
            new SavedSearchWriter($this->state, $this->saved),
            $guard
        );
    }

    public function testARefusingGuardWritesNothing(): void
    {
        $request = $this->request(['schema' => 'S', 'scope' => 'r', 'token' => 't', 'title' => 'x']);

        $response = $this->controller(new DenyAllWriteGuard())->save($request);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame([], $this->saved->listFor('S', 'r', SavedSearch::SEARCH, null));
    }

    public function testTheDefaultGuardRefusesAForgedPost(): void
    {
        /*
         * The point of the whole guard. A firewall would have let this
         * through: it carries a logged-in session, because forgery works
         * precisely by making the victim's browser attach one.
         */
        $csrf = new CsrfWriteGuard($this->tokens(), 'mas');
        $this->request();

        $forged = $this->request(['schema' => 'S', 'scope' => 'r', 'token' => 't', 'title' => 'x']);

        self::assertFalse($csrf->allows($forged));
        self::assertSame(403, $this->controller($csrf)->save($forged)->getStatusCode());
    }

    public function testTheDefaultGuardAcceptsItsOwnToken(): void
    {
        $manager = $this->tokens();
        $csrf = new CsrfWriteGuard($manager, 'mas');
        $this->request();

        $genuine = $this->request([
            'schema' => 'S', 'scope' => 'r', 'token' => 't', 'title' => 'x',
            $csrf->fieldName() => $csrf->token(),
        ]);

        self::assertTrue($csrf->allows($genuine));
    }

    public function testTheTokenFieldIsNamespacedByThePrefix(): void
    {
        // Two panels under two prefixes must not share an intention.
        self::assertNotSame(
            (new CsrfWriteGuard($this->tokens(), 'mas'))->fieldName(),
            (new CsrfWriteGuard($this->tokens(), 'yk'))->fieldName()
        );
    }

    private function tokens(): CsrfTokenManager
    {
        return new CsrfTokenManager(new UriSafeTokenGenerator(), new SessionTokenStorage($this->stack));
    }

    public function testAPassingGuardLetsTheSaveThrough(): void
    {
        $this->request();
        $token = $this->state->save('S', ['filters' => []]);

        $response = $this->controller($this->allowAll())->save(
            $this->request(['schema' => 'S', 'scope' => 'r', 'token' => $token, 'title' => 'Voleybol'])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $this->saved->listFor('S', 'r', SavedSearch::SEARCH, null));
    }

    public function testSavingKeepsTheTokenAlreadyInTheAddressBar(): void
    {
        // That is the whole story of the button: it makes the link you are
        // looking at permanent, instead of handing you a different one.
        $this->request();
        $token = $this->state->save('S', ['filters' => []]);

        $this->controller($this->allowAll())->save(
            $this->request(['schema' => 'S', 'scope' => 'r', 'token' => $token, 'title' => 'Voleybol'])
        );

        self::assertNotNull($this->saved->find('S', $token));
    }

    public function testAnExpiredTokenIsRefusedRatherThanSavedEmpty(): void
    {
        // Saying so beats keeping an empty search under a good name.
        $response = $this->controller($this->allowAll())->save(
            $this->request(['schema' => 'S', 'scope' => 'r', 'token' => 'yok', 'title' => 'Voleybol'])
        );

        self::assertSame(409, $response->getStatusCode());
    }

    public function testMissingFieldsAreRefused(): void
    {
        $response = $this->controller($this->allowAll())->save($this->request(['schema' => 'S']));

        self::assertSame(400, $response->getStatusCode());
    }

    public function testDeleteAnswersTheSameWhetherItWasMissingOrNotYours(): void
    {
        // Otherwise this endpoint tells you which tokens exist.
        $this->saved->save(new SavedSearch(
            token: 'baskasinin', schemaId: 'S', scope: 'r', title: 'X', criteria: [], ownerId: '999'
        ));

        $notYours = $this->controller($this->allowAll())
            ->delete($this->request(['schema' => 'S', 'token' => 'baskasinin']));
        $missing = $this->controller($this->allowAll())
            ->delete($this->request(['schema' => 'S', 'token' => 'hic-yok']));

        self::assertSame($notYours->getContent(), $missing->getContent());
    }

    private function allowAll(): WriteGuardInterface
    {
        return new class implements WriteGuardInterface {
            public function allows(Request $request): bool
            {
                return true;
            }
        };
    }
}
