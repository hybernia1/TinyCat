<?php
declare(strict_types=1);
namespace TinyCat\Core\Mail;

/** Settings owned by this capability; definitions are evaluated only for the editor. */
final class Settings
{
    /** @return list<\TinyCat\Core\Modules\SettingsSection> */
    public static function sections(): array { return [new \TinyCat\Core\Modules\SettingsSection('tinycat.mail.settings.email', 'email', self::section_email(...), 500)]; }

    /** @return array<mixed> */
    public static function section_email(): array
    {
        return [
                'label' => ['t' => 'settings.sections.email'],
                'icon' => 'mail',
                'fields' => [
                    ['key' => 'email.smtp', 'label' => ['t' => 'settings.fields.smtp'], 'type' => 'group', 'default' => \TinyCat\Core\Mail\Smtp::email_smtp_default_config(), 'span' => true, 'fields' => self::smtpFields()],
                    ['key' => 'email.templates', 'label' => ['t' => 'settings.fields.email_templates'], 'type' => 'flags', 'default' => \TinyCat\Core\Mail\Templates::email_template_default_states(), 'options' => array_combine(Templates::email_template_keys(), Templates::email_template_keys()), 'span' => true],
                ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function smtpFields(): array
    {
        $fields = [];
        $defaults = Smtp::email_smtp_default_config();
        foreach ([
            ['host', 'text', 190, 'smtp_host'], ['port', 'int', 65535, 'smtp_port'],
            ['username', 'text', 190, 'smtp_username'], ['password', 'password', 190, 'smtp_password'],
            ['encryption', 'text', 20, 'smtp_encryption'], ['from_address', 'email', 190, 'email_from'],
            ['from_name', 'text', 120, 'email_from_name'],
        ] as [$key, $type, $max, $label]) {
            $fields[] = ['key' => $key, 'type' => $type, 'default' => $defaults[$key], 'max' => $max, 'min' => 1,
                'optional' => $key !== 'port', 'label' => ['t' => 'settings.fields.' . $label]];
        }
        $fields[4]['normalize'] = static fn (string $value): array => [strtolower($value), 'string'];
        return $fields;
    }

}
