<?php
declare(strict_types=1);

namespace TinyCat\Core\Mail;

use TinyCat\Core\Modules\SettingsSection;

/** Settings owned by this capability; definitions are evaluated only for the editor. */
final class Settings
{
    /** @return list<SettingsSection> */
    public static function sections(): array
    {
        return [new SettingsSection('tinycat.mail.settings.email', 'email', self::section_email(...), 500)];
    }

    /** @return array<mixed> */
    public static function section_email(): array
    {
        $defaults = Smtp::email_smtp_default_config();
        $states = Templates::email_template_default_states();
        $keys = array_keys($states);
        return [
            'label' => ['t' => 'settings.sections.email'],
            'icon' => 'mail',
            'fields' => [
                ['key' => 'email.smtp', 'label' => ['t' => 'settings.fields.smtp'], 'type' => 'group', 'default' => $defaults, 'span' => true, 'fields' => self::smtpFields($defaults)],
                ['key' => 'email.templates', 'label' => ['t' => 'settings.fields.email_templates'], 'type' => 'flags', 'default' => $states, 'options' => array_combine($keys, $keys), 'span' => true],
            ],
        ];
    }

    /** @param array<mixed> $defaults
     * @return list<array<string, mixed>> */
    private static function smtpFields(array $defaults): array
    {
        $fields = [];
        foreach ([
            ['host', 'text', 190, 'smtp_host'], ['port', 'int', 65535, 'smtp_port'],
            ['username', 'text', 190, 'smtp_username'], ['password', 'password', 190, 'smtp_password'],
            ['encryption', 'select', 20, 'smtp_encryption'], ['from_address', 'email', 190, 'email_from'],
            ['from_name', 'text', 120, 'email_from_name'],
        ] as [$key, $type, $max, $label]) {
            $field = ['key' => $key, 'type' => $type, 'default' => $defaults[$key], 'max' => $max, 'min' => 1,
                'optional' => !in_array($key, ['port', 'encryption'], true), 'label' => ['t' => 'settings.fields.' . $label]];
            if ($key === 'encryption') {
                $field['options'] = Smtp::ENCRYPTION;
            }
            $fields[] = $field;
        }
        return $fields;
    }
}
