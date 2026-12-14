<?php
declare(strict_types=1);

namespace TinyCat\Core\Identity;

use Throwable;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Security\Captcha;
use TinyCat\Core\Security\RequestLimits;
use TinyCat\Database\Connection;
use TinyCat\Database\Query;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Support\Languages;
use TinyCat\Support\Localization;

/** HTTP actions orchestrate input, policies and domain operations. */
final class Actions
{
    /**
     * @return array<mixed>
     */
    public static function registration_input(): array
    {
        return Registration::input([
            'username' => Request::current()->input('username', ''),
            'email' => Request::current()->input('email', ''),
            'password' => Request::current()->input('password', ''),
            'password_confirm' => Request::current()->input('password_confirm', ''),
            'platform_terms' => Request::current()->input('platform_terms', ''),
        ]);
    }

    /**
     * @return array<mixed>
     */
    public static function registration_request(): array
    {
        $next = Login::auth_request_next_url();

        if (!(bool) Startup::option('auth.registration.enabled', false)) {
            Response::error(Localization::t('auth.registration_disabled'), 403, 'registration_disabled');
        }

        RequestLimits::requireAllowed('registration');

        if (!Captcha::check('register')) {
            Response::error(Localization::t('auth.invalid_captcha'), 422, 'captcha_invalid', [
                'errors' => ['captcha' => [Localization::t('auth.invalid_captcha')]],
                'captcha' => Captcha::configuration('register'),
            ]);
        }

        $registration = Actions::registration_input();
        $errors = (array) $registration['errors'];

        if ($errors !== []) {
            Response::error(implode(' ', $errors), 422, 'validation_error', [
                'errors' => (array) ($registration['field_errors'] ?? []),
                'captcha' => Captcha::configuration('register'),
            ]);
        }

        try {
            $result = Integration::register($registration);
        } catch (Throwable $exception) {
            Failure::report($exception);
            Response::error(Localization::t('auth.registration_failed'), 500, 'registration_failed', [
                'captcha' => Captcha::configuration('register'),
            ]);
        }

        $userId = (int) $result['user_id'];
        $status = (string) $result['status'];

        $data = $result + ['redirect' => Login::auth_url_with_next('/login', $next)];

        if ($status === 'active') {
            Authentication::authLogin($userId);
            $data['user'] = \TinyCat\Core\Identity\Resource::identity(Authentication::auth());
            $data['redirect'] = Login::auth_redirect_after_login(Authentication::auth(), $next);
        }

        return $data;
    }

    /**
     * @return array<mixed>
     */
    public static function tc_admin_users_filters(): array
    {
        $role = (string) Request::current()->query('role', '');
        $status = (string) Request::current()->query('status', '');

        if (!array_key_exists($role, Roles::coreAdminLabels())) {
            $role = '';
        }

        if (!in_array($status, Administration::statuses(), true)) {
            $status = '';
        }

        return [
            'q' => \TinyCat\Core\Ui\Admin\Views::admin_filter_text((string) Request::current()->query('q', '')),
            'role' => $role,
            'status' => $status,
            'updated_from' => ReadModel::tc_admin_user_filter_date((string) Request::current()->query('updated_from', '')),
            'updated_to' => ReadModel::tc_admin_user_filter_date((string) Request::current()->query('updated_to', '')),
        ] + \TinyCat\Core\Ui\Admin\Views::sortState(ReadModel::SORT);
    }

    /** @param array<mixed>|int $user */
    public static function tc_admin_user_require_deletable(array|int $user): void
    {
        $user = is_array($user) ? $user : ReadModel::tc_admin_user_by_id($user);

        if ($user !== null && Administration::isPrimary((int) ($user['id'] ?? 0))) {
            Response::error(Localization::t('users.messages.super_admin_protected'), 409, 'super_admin_protected');
        }
    }

    /**
     * @return array<mixed>
     */
    public static function tc_admin_user_payload(?int $id = null): array
    {
        $existing = $id === null ? null : ReadModel::tc_admin_user_by_id($id);
        $input = self::adminUserInput($id);
        $actor = Authentication::auth();
        return self::accountWrite(static fn (): array => Administration::prepare(is_array($actor) ? $actor : [], $input, $existing));
    }

    /**
     * @param array<mixed> $actor
     * @return array<mixed>
     */
    public static function user_profile_require_edit_target(array $actor, int $authorId): array
    {
        $target = $authorId > 0 ? Connection::find('users', ['id' => $authorId]) : null;

        if ($target === null || !Profile::canEdit($target, $actor)) {
            Response::error(Localization::t('auth.forbidden'), 403, 'forbidden');
        }

        return $target;
    }

    /**
     * @param array<mixed> $user
     * @param array<mixed> $actor
     * @return array<mixed>
     */
    public static function user_profile_update_request(array $user, array $actor): array
    {
        $updated = self::profileWrite($user, static fn (): array => Profile::update($user, $actor, (array) Request::current()->input(), array_keys(Languages::language_packages())));
        if ((int) ($actor['id'] ?? 0) === (int) ($user['id'] ?? 0)) {
            Localization::locale((string) $updated['locale']);
        }
        return [
            'user' => \TinyCat\Core\Identity\Resource::identity($updated),
            'message' => Localization::t('account.messages.profile_saved'), 'code' => 'profile_saved',
        ];
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function user_email_update_request(array $user): array
    {
        $actor = Authentication::auth();
        $updated = self::profileWrite($user, static fn (): array => Profile::email($user, is_array($actor) ? $actor : [], (array) Request::current()->input()));
        return [
            'user' => \TinyCat\Core\Identity\Resource::identity($updated),
            'message' => Localization::t('account.messages.profile_saved'), 'code' => 'profile_saved',
        ];
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function user_password_update_request(array $user): array
    {
        $actor = Authentication::auth();
        $hash = self::profileWrite($user, static fn (): string => Profile::password($user, is_array($actor) ? $actor : [], (array) Request::current()->input()));
        if (!Authentication::authLogin((int) $user['id'], expectedPassword: $hash)) {
            Authentication::authLogout();
        }
        return ['message' => Localization::t('account.messages.password_saved'), 'code' => 'password_saved'];
    }

    /**
     * @param array<mixed> $filters
     * @return array<mixed>
     */
    public static function tc_admin_users_page(?array $filters = null, ?int $total = null): array
    {
        $filters ??= Actions::tc_admin_users_filters();
        $query = ReadModel::tc_admin_users_query($filters);
        $pagination = \TinyCat\Core\Ui\Admin\Views::paginationMeta(
            $total ?? $query->count(),
            \TinyCat\Core\Ui\Admin\Views::admin_page(),
            \TinyCat\Core\Ui\Admin\Views::admin_per_page()
        );
        $items = $query->order(Query::sortOrder(ReadModel::SORT, $filters))->limit((int) $pagination['per_page'], (int) $pagination['offset'])->all();

        return [
            'items' => $items,
            'pagination' => $pagination + [
                'to' => $pagination['total'] === 0 ? 0 : $pagination['offset'] + count($items),
            ],
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function tc_admin_users_api_payload(?int $id = null): array
    {
        $filters = Actions::tc_admin_users_filters();
        $stats = ReadModel::tc_admin_users_stats();
        $unfiltered = array_filter(array_intersect_key($filters, array_flip(['q', 'role', 'status', 'updated_from', 'updated_to'])), static fn (mixed $value): bool => $value !== '') === [];
        $page = Actions::tc_admin_users_page($filters, $unfiltered ? $stats['total'] : null);
        $primaryId = Administration::primaryId();
        $users = array_map(static fn (array $user): array => Resource::user($user, $primaryId), $page['items']);
        $payload = [
            'items' => $users,
            'pagination' => $page['pagination'],
            'stats' => $stats,
            'roles' => Roles::coreAdminLabels(),
            'statuses' => Views::statusLabels(),
            'filters' => $filters,
        ];

        if ($id !== null) {
            $payload['id'] = $id;
            $item = ReadModel::tc_admin_user_by_id($id) ?? [];
            $payload['item'] = \TinyCat\Core\Identity\Resource::user($item, $primaryId);
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    public static function emailIssue(string $code): array
    {
        $key = match ($code) {
            'email_invalid' => 'account.messages.email_invalid',
            'email_taken' => 'account.messages.email_taken',
            default => throw new \LogicException('Unknown email issue.'),
        };
        return Response::issue($code, Localization::t($key));
    }

    /** @template T
     * @param callable(): T $write
     * @return T */
    public static function accountWrite(callable $write): mixed
    {
        try {
            return $write();
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->issues as $field => $keys) {
                foreach ($keys as $key) {
                    $code = match ($key) {
                        'account.messages.email_invalid' => 'email_invalid',
                        'account.messages.email_taken' => 'email_taken',
                        'users.messages.username_invalid' => 'user_username_invalid',
                        'users.messages.username_taken' => 'user_username_taken',
                        'users.validation.password_required' => 'user_password_required',
                        'users.messages.super_admin_protected' => 'user_super_admin_protected',
                        'settings.messages.invalid_language' => 'settings_invalid_language',
                        'account.messages.current_password_invalid' => 'current_password_invalid',
                        default => 'invalid_value',
                    };
                    $params = match ($key) {
                        'users.validation.password_max' => ['max' => (string) Passwords::maxLength()],
                        'users.validation.password_min', 'account.messages.password_short' => ['min' => (string) Passwords::minLength()],
                        default => [],
                    };
                    $errors[$field][] = Response::issue($code, Localization::t($key, $params), $params);
                }
            }
            Response::validation($errors);
        } catch (\DomainException $exception) {
            [$status, $key] = match ($exception->getMessage()) {
                'user_not_found' => [404, 'users.messages.not_found'],
                'forbidden' => [403, 'auth.forbidden'],
                'super_admin_protected' => [409, 'users.messages.super_admin_protected'],
                default => throw $exception,
            };
            Response::error(Localization::t($key), $status, $exception->getMessage());
        }
    }

    public static function adminUserCreate(): int
    {
        $actor = Authentication::auth();
        $input = self::adminUserInput();
        return self::accountWrite(static fn (): int => Administration::create(is_array($actor) ? $actor : [], $input));
    }

    /** @param array<mixed> $user
     * @return array<mixed> */
    public static function adminUserUpdate(array $user): array
    {
        $actor = Authentication::auth();
        $actor = is_array($actor) ? $actor : [];
        $prepared = self::tc_admin_user_payload((int) $user['id']);
        return self::accountWrite(static fn (): array => Avatars::admin_user_avatar_save($user, [], null,
            static fn (array $locked): array => Administration::persist($actor, $locked, $prepared)));
    }

    /** @template T
     * @param array<mixed> $user
     * @param callable(): T $write
     * @return T */
    private static function profileWrite(array $user, callable $write): mixed
    {
        if ((int) ($user['id'] ?? 0) < 1) {
            Response::error(Localization::t('auth.login_required'), 401, 'unauthorized', ['redirect' => '/login']);
        }
        return self::accountWrite($write);
    }

    /** @return array<mixed> */
    private static function adminUserMessages(): array
    {
        return [
            'username.required' => Localization::t('users.validation.username_required'),
            'username.string' => Localization::t('users.validation.username_invalid'),
            'username.max' => Localization::t('users.validation.username_max'),
            'password.required' => Localization::t('users.validation.password_required'),
            'password.string' => Localization::t('users.validation.password_required'),
            'password.min' => Localization::t('users.validation.password_min', ['min' => (string) Passwords::minLength()]),
            'password.max' => Localization::t('users.validation.password_max', ['max' => (string) Passwords::maxLength()]),
            'role.required' => Localization::t('users.validation.role_required'),
            'role.string' => Localization::t('users.validation.role_invalid'),
            'role.in' => Localization::t('users.validation.role_invalid'),
            'status.required' => Localization::t('users.validation.status_required'),
            'status.string' => Localization::t('users.validation.status_invalid'),
            'status.in' => Localization::t('users.validation.status_invalid'),
        ];
    }

    /** @return array<mixed> */
    private static function adminUserInput(?int $id = null): array
    {
        $passwordRule = 'nullable|string';
        $rules = [
            'email' => 'nullable|string|max:' . Email::maxLength(),
            'password' => $passwordRule,
            'role' => 'required|string|in:' . implode(',', Roles::rolesWith('managed_by_core_admin')),
            'status' => ($id === null ? 'required|' : '') . 'string|in:' . implode(',', Administration::statuses()),
        ];

        if ($id === null) {
            $rules = ['username' => 'required|string|max:' . Usernames::maxLength()] + $rules;
        }

        $data = Request::current()->validated($rules, self::adminUserMessages());

        $data['bio'] = Request::current()->input('bio', '');
        return $data;
    }
}
