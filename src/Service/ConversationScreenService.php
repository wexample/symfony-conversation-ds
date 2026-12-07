<?php

namespace Wexample\SymfonyConversationDs\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Wexample\Helpers\Helper\ClassHelper;
use Wexample\SymfonyConversation\Entity\Conversation;
use Wexample\SymfonyConversation\Entity\ConversationParticipant;
use Wexample\SymfonyConversation\Interface\ConversationPersonPresenterInterface;
use Wexample\SymfonyConversation\Repository\ConversationRepository;
use Wexample\SymfonyConversation\Repository\MessageRepository;
use Wexample\SymfonyConversation\Repository\UserParticipantRepository;
use Wexample\SymfonyConversation\Service\ConversationChatPropsService;
use Wexample\SymfonyConversationDs\DependencyInjection\WexampleSymfonyConversationDsExtension;
use Wexample\SymfonyConversationDs\Interface\ConversationPinProviderInterface;
use Wexample\SymfonyConversationDs\Interface\ConversationStarterProviderInterface;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;

/**
 * The conversations of the person signed in as one screen draws them: a tab
 * each — what the application pins first (ConversationPinProviderInterface),
 * then the conversations between people, the one that last spoke first —, the
 * chat of the one open, and who else than people one may start one with
 * (ConversationStarterProviderInterface).
 */
final readonly class ConversationScreenService
{
    /** The component a conversation between people is drawn by. */
    final public const string CHAT_COMPONENT = '@WexampleSymfonyConversationBundle/vue/collection/chat/conversation-chat';

    public function __construct(
        private ConversationRepository $conversations,
        private UserParticipantRepository $userParticipants,
        private MessageRepository $messages,
        private ConversationPersonPresenterInterface $presenter,
        private ConversationChatPropsService $chatProps,
        /** @var iterable<ConversationPinProviderInterface> */
        #[AutowireIterator(ConversationPinProviderInterface::TAG)]
        private iterable $pinProviders,
        #[Autowire(param: WexampleSymfonyConversationDsExtension::PARAMETER_PEOPLE)]
        private bool $people,
        /** @var iterable<ConversationStarterProviderInterface> */
        #[AutowireIterator(ConversationStarterProviderInterface::STARTER_TAG)]
        private iterable $starterProviders = [],
    ) {
    }

    /** Whether the people of the application write to each other here. */
    public function hasPeople(): bool
    {
        return $this->people;
    }

    /**
     * Who else than people one may start a conversation with, every provider's.
     *
     * @return list<array{key: string, label: string, avatar?: array, help?: string}>
     */
    public function starters(UserEntityInterface $user): array
    {
        $starters = [];

        foreach ($this->starterProviders as $provider) {
            array_push($starters, ...$provider->getStarters($user));
        }

        return $starters;
    }

    /** A new conversation with the starter of that key; none when no provider has it. */
    public function start(string $key, UserEntityInterface $user): ?Conversation
    {
        foreach ($this->starterProviders as $provider) {
            if ($conversation = $provider->start($key, $user)) {
                return $conversation;
            }
        }

        return null;
    }

    public static function isBetweenPeople(Conversation $conversation): bool
    {
        return Conversation::class === ClassHelper::getRealClassPath($conversation);
    }

    /**
     * The tabs, each with what opens it (`key`) and its chat, asked only of
     * the one open.
     *
     * @return list<array{key: string, label: string, avatar?: array, unread: int, chat: callable(): array}>
     */
    public function tabs(UserEntityInterface $user): array
    {
        $tabs = [];

        foreach ($this->pinProviders as $provider) {
            array_push($tabs, ...$provider->getPinnedConversations($user));
        }

        if (! $this->people) {
            return $tabs;
        }

        foreach ($this->conversations->queryForUser($user)->getQuery()->getResult() as $conversation) {
            if (! self::isBetweenPeople($conversation)) {
                continue;
            }

            $me = $this->userParticipants->findOneByConversationAndUser($conversation, $user);
            // Archived by the reader: out of their tabs.
            if ($me?->isArchived()) {
                continue;
            }

            $others = array_values(array_filter(
                $conversation->getParticipants()->toArray(),
                fn ($participant) => $participant !== $me
            ));

            $tabs[] = [
                'key' => (string) $conversation->getId(),
                'label' => $this->titleOf($conversation, $others),
                'avatar' => $others ? $this->face($others[0]) : null,
                'unread' => $me ? $this->messages->countUnreadFor($me) : 0,
                'chat' => fn () => [
                    'component' => self::CHAT_COMPONENT,
                    'props' => $this->chatProps->props($conversation, $user),
                ],
            ];
        }

        return $tabs;
    }

    /** What it is called: its title, else the people the reader talks with. */
    public function titleOf(Conversation $conversation, array $others): string
    {
        return $conversation->getTitle()
            ?: implode(', ', array_map(fn ($participant) => $participant->getLabel(), $others));
    }

    /** @return array{label: string, src: ?string, emoji: ?string} */
    private function face(ConversationParticipant $participant): array
    {
        $person = $this->presenter->present($participant);

        return ['label' => $person['label'], 'src' => $person['src'], 'emoji' => $person['emoji']];
    }
}
