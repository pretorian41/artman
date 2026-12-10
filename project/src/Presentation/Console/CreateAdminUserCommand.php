<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Application\User\AdminUserService;
use App\Application\User\InvalidAdminUserException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The password is prompted for in hidden mode or read from the ADMIN_PASSWORD variable
 * (for non-interactive runs). It is never passed as an argument,
 * so that it does not end up in the shell history.
 *
 * Output uses the admin translation domain, in the default locale (framework.default_locale).
 * The command and argument descriptions are developer-facing texts (bin/console list), in English.
 */
#[AsCommand(name: 'app:admin:create', description: 'Create an administrator or change their password')]
final readonly class CreateAdminUserCommand
{
    public function __construct(
        private AdminUserService $adminUsers,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(InputInterface $input, SymfonyStyle $io, #[Argument('Administrator email')] string $email): int
    {
        $password = getenv('ADMIN_PASSWORD') ?: null;

        if (null === $password) {
            if (!$input->isInteractive()) {
                $io->error($this->trans('console.admin_create.password_required'));

                return Command::FAILURE;
            }

            $password = (string) $io->askHidden($this->trans('console.admin_create.password'));
            if ($password !== (string) $io->askHidden($this->trans('console.admin_create.password_repeat'))) {
                $io->error($this->trans('console.admin_create.password_mismatch'));

                return Command::FAILURE;
            }
        }

        try {
            $created = $this->adminUsers->createOrUpdate($email, $password);
        } catch (InvalidAdminUserException $e) {
            $io->error($e->trans($this->translator));

            return Command::FAILURE;
        }

        $io->success($this->trans($created ? 'console.admin_create.created' : 'console.admin_create.updated', ['email' => $email]));

        return Command::SUCCESS;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function trans(string $id, array $parameters = []): string
    {
        return $this->translator->trans($id, $parameters, 'admin');
    }
}
