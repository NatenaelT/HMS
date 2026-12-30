<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use InvalidArgumentException;

/**
 * Renders a bilingual notification template (spec §33) for a given event key,
 * locale and parameters. English is the guaranteed fallback when a locale has no
 * entry for an event. `:placeholder` tokens are filled from the params; an
 * unknown event key is a programming error and throws.
 */
final class NotificationComposer
{
    /**
     * @param  array<string, scalar|null>  $params
     * @return array{title: string, body: string}
     */
    public function render(string $eventKey, string $locale, array $params = []): array
    {
        $templates = NotificationTemplates::all();
        if (! isset($templates[$eventKey])) {
            throw new InvalidArgumentException("Unknown notification event: {$eventKey}");
        }

        $byLocale = $templates[$eventKey];
        $template = $byLocale[$locale] ?? $byLocale['en'];

        return [
            'title' => $this->interpolate($template['title'], $params),
            'body' => $this->interpolate($template['body'], $params),
        ];
    }

    /** @param array<string, scalar|null> $params */
    private function interpolate(string $text, array $params): string
    {
        foreach ($params as $key => $value) {
            $text = str_replace(':'.$key, (string) ($value ?? ''), $text);
        }

        return $text;
    }
}
