<?php

declare(strict_types=1);

namespace App\Application\User;

use App\Domain\User\Entity\AdminUser;
use App\Domain\User\Repository\AdminUserRepositoryInterface;
use Artman\TranslatableText\TranslatableText;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class AdminUserService
{
    public const int MIN_PASSWORD_LENGTH = 12;

    public function __construct(
        private AdminUserRepositoryInterface $users,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    /**
     * Creates an administrator or changes the password of an existing one.
     *
     * @return bool true if the user was created
     */
    public function createOrUpdate(string $email, string $plainPassword): bool
    {
        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new InvalidAdminUserException(new TranslatableText('admin_user.invalid_email'));
        }
        if (mb_strlen($plainPassword) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidAdminUserException(new TranslatableText('admin_user.password_too_short', ['min' => self::MIN_PASSWORD_LENGTH]));
        }

        $user = $this->users->findByEmail($email);
        $created = null === $user;
        $user ??= new AdminUser($email);

        $user->changePassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $this->users->save($user);

        return $created;
    }
}
