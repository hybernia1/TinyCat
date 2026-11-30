<?php
declare(strict_types=1);
namespace TinyCat\Social\Search;

use TinyCat\Http\Request;

final class Api
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        $api = $api->forPublicWeb();
        $api->get('/social/search/suggestions', self::suggestions(...), 'user');
    }

    /** @return array<string, mixed> */
    public static function suggestions(Request $request): array
    {
        $request->validated(['q' => 'string|max:80', 'type' => 'string|in:all,tag,user', 'limit' => 'integer|min:1|max:12']);
        return self::editorSuggestions((string) $request->input('q', ''), (string) $request->input('type', 'all'), (int) $request->input('limit', 8));
    }
    /**
     * @return array<mixed>
     */
    public static function editorSuggestions(string $query, string $type = 'all', int $limit = 8): array
    {
        $query = trim($query);
        $type = in_array($type, ['all', 'tag', 'user'], true) ? $type : 'all';
        $limit = max(1, min(12, $limit));
        $payload = [
            'query' => $query,
            'type' => $type,
            'tags' => [],
            'users' => [],
        ];

        $selected = match ($type) { 'tag' => ['tags'], 'user' => ['users'], default => ['tags', 'users'] };
        $suggestions = \TinyCat\Core\Discovery\Search::suggestions($query, $limit, $selected, minimum: 1);
        if (in_array('tags', $selected, true)) {
            $seen = [];
            $tagQuery = \TinyCat\Social\Posts\Tags::normalizeTag($query);

            foreach (($suggestions['tags'] ?? []) as $tag) {
                $name = \TinyCat\Social\Posts\Tags::normalizeTag((string) ($tag['title'] ?? $tag['name'] ?? ''));

                if ($name === '' || isset($seen[$name])) {
                    continue;
                }

                $seen[$name] = true;
                $payload['tags'][] = [
                    'id' => (int) ($tag['id'] ?? 0),
                    'type' => 'tag',
                    'title' => '#' . $name,
                    'value' => $name,
                    'url' => \TinyCat\Social\Posts\Tags::tag_url($name),
                ];
            }

            if ($tagQuery !== '' && !isset($seen[$tagQuery])) {
                array_unshift($payload['tags'], [
                    'id' => 0,
                    'type' => 'tag',
                    'title' => '#' . $tagQuery,
                    'value' => $tagQuery,
                    'url' => \TinyCat\Social\Posts\Tags::tag_url($tagQuery),
                ]);
            }

            $payload['tags'] = array_slice($payload['tags'], 0, $limit);
        }

        if (in_array('users', $selected, true) && $query !== '') {
            foreach (($suggestions['users'] ?? []) as $user) {
                $username = \TinyCat\Core\Identity\Usernames::normalize((string) ($user['title'] ?? $user['username'] ?? ''));

                if (!\TinyCat\Core\Identity\Usernames::valid($username)) {
                    continue;
                }

                $payload['users'][] = [
                    'id' => (int) ($user['id'] ?? 0),
                    'type' => 'user',
                    'title' => '@' . $username,
                    'value' => $username,
                    'url' => (string) ($user['url'] ?? ''),
                    'avatar_url' => (string) ($user['avatar_url'] ?? ''),
                ];
            }
        }

        return $payload;
    }

}
