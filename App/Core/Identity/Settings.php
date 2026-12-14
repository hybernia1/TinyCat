<?php
declare(strict_types=1);

namespace TinyCat\Core\Identity;

use TinyCat\Core\Modules\SettingsSection;

/** Settings owned by this capability; definitions are evaluated only for the editor. */
final class Settings
{
    /** @return list<SettingsSection> */
    public static function sections(): array
    {
        return [new SettingsSection('tinycat.accounts.settings.security', 'security', self::section_security(...), 402)];
    }

    /** @return array<mixed> */
    public static function section_security(): array
    {
        return [
                'label' => ['t' => 'settings.sections.security'],
                'icon' => 'shield',
                'fields' => [
                    ['key' => 'auth.registration.enabled', 'label' => ['t' => 'settings.fields.registration_enabled'], 'type' => 'bool', 'default' => false],
                    ['key' => 'auth.registration.auto_approve', 'label' => ['t' => 'settings.fields.registration_auto_approve'], 'type' => 'bool', 'default' => false],
                ],
        ];
    }
}
