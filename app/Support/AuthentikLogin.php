<?php

namespace App\Support;

use App\Exceptions\AuthentikLoginRefused;
use App\Models\User;
use App\Models\UserAction;
use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

/**
 * Sign-in through Authentik (OpenID Connect). A local user is tied to their Authentik account by
 * `users.authentik_id` (the "sub" claim). An existing account is linked by email only when Authentik
 * says the email is verified; otherwise its owner connects from their profile. Anyone else gets a new
 * account with no role, which an admin then grants access to.
 */
class AuthentikLogin
{
    public const SESSION_SIGNED_IN = 'authentik.signed_in';

    public const SESSION_CONNECT_USER_ID = 'authentik.connect_user_id';

    public static function isConfigured(): bool
    {
        return filled(config('services.authentik.base_url'))
            && filled(config('services.authentik.client_id'))
            && filled(config('services.authentik.client_secret'));
    }

    public static function passwordLoginEnabled(): bool
    {
        return (bool) config('authorization.password_login', true);
    }

    public static function buttonLabel(): string
    {
        return (string) config('services.authentik.button_label', 'Sign in with Authentik');
    }

    public static function logoutUrl(): ?string
    {
        $logoutUrl = config('services.authentik.logout_url');

        return filled($logoutUrl) ? (string) $logoutUrl : null;
    }

    public static function driver(): AbstractProvider
    {
        /** @var AbstractProvider $driver */
        $driver = Socialite::driver('authentik');
        $driver->setScopes(['openid', 'profile', 'email']);
        $driver->enablePKCE();

        if (blank(config('services.authentik.redirect'))) {
            $driver->redirectUrl(route('auth.authentik.callback'));
        }

        return $driver;
    }

    /**
     * @throws AuthentikLoginRefused
     */
    public static function findOrCreateUser(SocialiteUser $authentikUser): User
    {
        $authentikId = (string) $authentikUser->getId();

        $linkedUser = User::withTrashed()->where('authentik_id', $authentikId)->first();

        if ($linkedUser !== null) {
            if ($linkedUser->trashed()) {
                throw new AuthentikLoginRefused('This account has been removed. Please contact an administrator.');
            }

            return $linkedUser;
        }

        $email = trim((string) $authentikUser->getEmail());

        if ($email === '') {
            throw new AuthentikLoginRefused('Your Authentik account has no email address. Add one in Authentik, then try again.');
        }

        $existingUser = User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->first();

        if ($existingUser !== null) {
            return self::linkByEmail($existingUser, $authentikUser);
        }

        $user = new User;
        $user->forceFill([
            'name' => self::displayName($authentikUser, $email),
            'email' => $email,
            'authentik_id' => $authentikId,
            'password' => Str::random(64),
            'role' => 'user',
            'status' => 'active',
        ])->save();

        UserAction::log('authentik_signup', null, null, $user);

        return $user;
    }

    /**
     * Tie a signed-in user to the Authentik account they just proved they own.
     *
     * @throws AuthentikLoginRefused
     */
    public static function connect(User $user, SocialiteUser $authentikUser): void
    {
        $authentikId = (string) $authentikUser->getId();

        $currentHolder = User::withTrashed()->where('authentik_id', $authentikId)->first();

        if ($currentHolder !== null && $currentHolder->isNot($user)) {
            throw new AuthentikLoginRefused('That Authentik account is already connected to another user here.');
        }

        if ($user->authentik_id === $authentikId) {
            return;
        }

        $user->forceFill(['authentik_id' => $authentikId])->save();

        UserAction::log('link_authentik', null, ['via' => 'profile'], $user);
    }

    /**
     * @throws AuthentikLoginRefused
     */
    private static function linkByEmail(User $existingUser, SocialiteUser $authentikUser): User
    {
        if ($existingUser->authentik_id !== null) {
            throw new AuthentikLoginRefused('An account with this email is already connected to a different Authentik account. Please contact an administrator.');
        }

        if (! self::emailIsVerified($authentikUser)) {
            throw new AuthentikLoginRefused(self::passwordLoginEnabled()
                ? 'An account with this email already exists. Sign in with your password, then connect Authentik from your profile.'
                : 'An account with this email already exists but is not connected to Authentik yet. Please contact an administrator.');
        }

        $existingUser->forceFill(['authentik_id' => (string) $authentikUser->getId()])->save();

        UserAction::log('link_authentik', null, ['via' => 'verified_email'], $existingUser);

        return $existingUser;
    }

    private static function emailIsVerified(SocialiteUser $authentikUser): bool
    {
        $claims = $authentikUser instanceof AbstractUser ? $authentikUser->getRaw() : [];

        return ($claims['email_verified'] ?? false) === true;
    }

    private static function displayName(SocialiteUser $authentikUser, string $email): string
    {
        $name = trim((string) ($authentikUser->getName() ?: $authentikUser->getNickname()));

        return $name !== '' ? Str::limit($name, 255, '') : Str::before($email, '@');
    }
}
