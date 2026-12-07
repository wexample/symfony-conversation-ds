<?php

namespace Wexample\SymfonyConversationDs\Controller\Pages;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyConversation\Entity\Conversation;
use Wexample\SymfonyConversation\Repository\UserParticipantRepository;
use Wexample\SymfonyConversation\Service\ConversationService;
use Wexample\SymfonyConversationDs\Service\ConversationScreenService;
use Wexample\SymfonyConversationDs\Traits\SymfonyConversationDsBundleClassTrait;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyLoader\Controller\AbstractPagesController;

/**
 * The conversations of the person signed in, one screen made to be held in
 * the dock's panel: a tab each in a column of faces — the agent's first —,
 * the open one's chat beside them, a tab to start one with someone at their
 * foot. A tab opens the screen again in the same place (`self`), on it.
 */
#[IsGranted('IS_AUTHENTICATED')]
#[Route(path: 'conversations/', name: 'conversation_')]
final class ConversationController extends AbstractPagesController
{
    use SymfonyConversationDsBundleClassTrait;

    public const string ROUTE_INDEX = 'conversation_index';

    public const string ROUTE_WITH = 'conversation_with';

    public const string ROUTE_START = 'conversation_start';

    public const string ROUTE_ARCHIVE = 'conversation_archive';

    /** What an archiving link carries, checked against the conversation it names. */
    public const string QUERY_TOKEN = 'token';

    /** The tab open: a conversation's key; `new` for the one starting. */
    public const string QUERY_OPEN = 'open';

    public const string OPEN_NEW = 'new';

    #[Route(path: '', name: 'index')]
    public function index(Request $request, ConversationScreenService $screen, CsrfTokenManagerInterface $tokens): Response
    {
        $tabs = $screen->tabs($this->getSignedIn());
        $starters = $screen->starters($this->getSignedIn());
        $open = (string) $request->query->get(self::QUERY_OPEN, '');
        // Something to start: people to write to, or an agent to talk with.
        $canStart = $screen->hasPeople() || [] !== $starters;

        if ('' === $open && $tabs) {
            $open = $tabs[0]['key'];
        }

        if (self::OPEN_NEW === $open && ! $canStart) {
            throw $this->createNotFoundException();
        }

        $chat = null;
        $items = [];

        foreach ($tabs as $tab) {
            $active = $tab['key'] === $open;
            $chat = $active ? ($tab['chat'])() : $chat;
            $items[] = [
                'key' => $tab['key'],
                'href' => $this->generateUrl(self::ROUTE_INDEX, [self::QUERY_OPEN => $tab['key']]),
                'label' => $tab['label'],
                'avatar' => $tab['avatar'] ?? null,
                'unread' => $tab['unread'] ?? 0,
                'active' => $active,
            ];
        }

        return $this->renderPage('index', [
            'conversation_tabs' => $items,
            'conversation_add' => $canStart ? [
                'href' => $this->generateUrl(self::ROUTE_INDEX, [self::QUERY_OPEN => self::OPEN_NEW]),
                'active' => self::OPEN_NEW === $open,
            ] : null,
            'conversation_chat' => $chat,
            'conversation_starting' => self::OPEN_NEW === $open,
            'conversation_starters' => array_map(fn (array $starter): array => $starter + [
                'href' => $this->generateUrl(self::ROUTE_START, ['key' => $starter['key']]),
            ], $starters),
            'conversation_people' => $screen->hasPeople(),
            // The open conversation, archived out of the reader's tabs: one held, a tab keyed by its id.
            // A link, followed where the screen is held — the dock's panel —, as a form posted would not be.
            'conversation_archive' => Uuid::isValid($open) ? $this->generateUrl(self::ROUTE_ARCHIVE, [
                'id' => $open,
                self::QUERY_TOKEN => $tokens->getToken(self::ROUTE_ARCHIVE.$open)->getValue(),
            ]) : null,
        ]);
    }

    /** The conversation out of the reader's tabs — theirs alone, nothing deleted —; back to the first tab. */
    #[Route(path: '{id}/archive', name: 'archive', requirements: ['id' => Requirement::UUID])]
    public function archive(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager,
        UserParticipantRepository $participants,
    ): Response {
        if (! $this->isCsrfTokenValid(self::ROUTE_ARCHIVE.$id, (string) $request->query->get(self::QUERY_TOKEN))) {
            throw $this->createAccessDeniedException();
        }

        $conversation = $entityManager->getRepository(Conversation::class)->find($id);
        $me = $conversation ? $participants->findOneByConversationAndUser($conversation, $this->getSignedIn()) : null;

        if (! $me) {
            throw $this->createNotFoundException();
        }

        $me->archive();
        $entityManager->flush();

        return $this->redirectToRoute(self::ROUTE_INDEX);
    }

    /** A new conversation with an agent — a starter's key —, on its own tab. */
    #[Route(path: 'start/{key}', name: 'start')]
    public function start(string $key, ConversationScreenService $screen): Response
    {
        $conversation = $screen->start($key, $this->getSignedIn())
            ?? throw $this->createNotFoundException();

        return $this->redirectToRoute(self::ROUTE_INDEX, [self::QUERY_OPEN => (string) $conversation->getId()]);
    }

    /** The conversation with that person, opened if none is held yet, on its tab. */
    #[Route(path: 'with/{user}', name: 'with', requirements: ['user' => Requirement::UUID])]
    public function with(
        string $user,
        EntityManagerInterface $entityManager,
        ConversationService $conversationService,
        ConversationScreenService $screen,
    ): Response {
        if (! $screen->hasPeople()) {
            throw $this->createNotFoundException();
        }

        $other = $entityManager->getRepository(UserEntityInterface::class)->find($user)
            ?? throw $this->createNotFoundException();

        $conversation = $conversationService->openWith($this->getSignedIn(), $other);

        return $this->redirectToRoute(self::ROUTE_INDEX, [self::QUERY_OPEN => (string) $conversation->getId()]);
    }

    private function getSignedIn(): UserEntityInterface
    {
        $user = $this->getUser();

        if (! $user instanceof UserEntityInterface) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
