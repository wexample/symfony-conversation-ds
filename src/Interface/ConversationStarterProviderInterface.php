<?php

namespace Wexample\SymfonyConversationDs\Interface;

use Wexample\SymfonyConversation\Entity\Conversation;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;

/**
 * Who else than a person one may start a conversation with — an agent —,
 * offered on the screen starting one, above the people: picked, a new
 * conversation with it opens, on its own tab. Tagged by being one (the
 * bundle's extension).
 */
interface ConversationStarterProviderInterface
{
    public const string STARTER_TAG = 'wexample_symfony_conversation_ds.starter_provider';

    /**
     * What it offers: each by `key`, what starts it; `label`; `avatar`
     * ({ label?, src?, emoji? }); `help`, a line saying what it is for.
     *
     * @return list<array{key: string, label: string, avatar?: array, help?: string}>
     */
    public function getStarters(UserEntityInterface $user): array;

    /** A new conversation with the one of that key; none when the key is not its own. */
    public function start(string $key, UserEntityInterface $user): ?Conversation;
}
