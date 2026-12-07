<?php

namespace App\Support;

use App\Http\Controllers\GameController;
use App\Models\Message;

/**
 * Where a chat message leads, besides the message itself: the picture, the
 * game, the room an invite names. A song plays on the chat page, so it has
 * nowhere else to go.
 */
final class ChatDestination
{
    /**
     * @return array{url: string, label_key: string, label_params: array<string, string>|\stdClass}|null
     */
    public static function for(Message $message): ?array
    {
        if ($message->sound_id) {
            return self::link(
                route('games.index', ['scene' => 'guster-house.exhibit']),
                'message.open_soundboard',
            );
        }

        if ($message->page_id && ($page = $message->page)) {
            return self::link(
                route('pages.show', $page),
                'notifications.see_'.PageMedia::kind($page),
            );
        }

        if ($message->book_id && ($book = $message->book)) {
            return self::link(route('books.show', $book), 'notifications.open_book');
        }

        if ($message->movie_tmdb_id) {
            return self::link(
                route('games.index', [
                    'movie' => $message->movie_tmdb_id,
                    'title' => $message->movie_title,
                ]),
                'notifications.see_movie',
            );
        }

        if ($message->collage_id) {
            return self::link(route('collages.archived'), 'notifications.see_collage');
        }

        if ($message->song_id) {
            return null;
        }

        $text = $message->message ?? '';

        if (preg_match(GameShareMessage::INVITE_MARKER, $text, $invite) === 1
            && in_array($invite[1], GamesWorld::sceneIds(), true)) {
            return self::link(
                route('games.index', ['scene' => $invite[1], 'with' => $message->user_id]),
                'notifications.go_to_place',
                ['place' => $invite[2]],
            );
        }

        if (preg_match('/\x{E000}([gm]):([a-z0-9-]+)\x{E000}/u', $text, $score) === 1) {
            return self::link(
                route('games.index', [$score[1] === 'g' ? 'game' : 'minigame' => $score[2]]),
                'notifications.play_game',
                ['game' => self::gameName($score[2])],
            );
        }

        return null;
    }

    /**
     * @param  array<string, string>  $params
     * @return array{url: string, label_key: string, label_params: array<string, string>|\stdClass}
     */
    private static function link(string $url, string $key, array $params = []): array
    {
        return [
            'url' => $url,
            'label_key' => $key,
            'label_params' => $params === [] ? new \stdClass : $params,
        ];
    }

    private static function gameName(string $slug): string
    {
        $games = GameController::games();

        if (isset($games[$slug]['name'])) {
            return $games[$slug]['name'];
        }

        if (in_array($slug, GamesWorld::MINIGAMES, true)) {
            return GamesWorld::minigameName($slug);
        }

        return $slug;
    }
}
