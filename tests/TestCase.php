<?php
declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\Session;
use App\Core\Uuid;
use App\Services\Auth\PasswordHasher;
use App\Services\Mailer;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Tests\Support\ArrayMailer;
use Tests\Support\Client;

abstract class TestCase extends BaseTestCase
{
    protected static ?Database $sharedDb = null;
    protected Database $db;
    protected ArrayMailer $mailer;
    protected PasswordHasher $hasher;
    public const PASSWORD = 'Correct-Horse-Battery-9';

    protected function setUp(): void
    {
        parent::setUp();
        self::$sharedDb ??= Database::connect(
            (string) Env::get('DB_HOST'), 3306, (string) Env::get('DB_NAME'), (string) Env::get('DB_USER'), (string) Env::get('DB_PASS')
        );
        $this->db = self::$sharedDb;
        $this->db->pdo()->beginTransaction(); // isolation : tout est annulé en tearDown
        $this->mailer = new ArrayMailer();
        $this->hasher = new PasswordHasher(defined('PASSWORD_ARGON2ID')
            ? ['memory_cost' => 1024, 'time_cost' => 1, 'threads' => 1] : ['cost' => 4]);
    }

    protected function tearDown(): void
    {
        if ($this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
        parent::tearDown();
    }

    protected function client(): Client
    {
        $c = new Container();
        $session = new Session();
        $c->instance(Database::class, $this->db);
        $c->instance(Session::class, $session);
        $c->instance(PasswordHasher::class, $this->hasher);
        $c->instance(Mailer::class, $this->mailer);
        return new Client(new App(dirname(__DIR__), $c), $session);
    }

    /** @return array<string,mixed> */
    protected function makeAntenne(string $code): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $est = (int) $this->db->value('SELECT id FROM establishments LIMIT 1');
        $id = $this->db->insert('antennes', [
            'uuid' => Uuid::v4(), 'establishment_id' => $est, 'code' => $code, 'name' => "Antenne $code",
            'is_headquarters' => 0, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return $this->db->one('SELECT * FROM antennes WHERE id = ?', [$id]);
    }

    /**
     * @param list<string> $roleCodes
     * @param list<string> $antenneCodes codes d'antennes, ou 'ALL'
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    protected function makeUser(string $email, array $roleCodes, array $antenneCodes, array $extra = []): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('users', $extra + [
            'uuid' => Uuid::v4(), 'email' => $email, 'display_name' => 'Fictif ' . $email,
            'password_hash' => $this->hasher->hash(self::PASSWORD), 'user_type' => 'STAFF', 'status' => 'ACTIVE',
            'must_change_password' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ($roleCodes as $rc) {
            $this->db->execute(
                'INSERT INTO user_roles (user_id, role_id, valid_from) SELECT ?, id, ? FROM roles WHERE code = ?',
                [$id, '2000-01-01 00:00:00', $rc]
            );
        }
        foreach ($antenneCodes as $ac) {
            $aid = $ac === 'ALL' ? null : (int) $this->db->value('SELECT id FROM antennes WHERE code = ?', [$ac]);
            $this->db->insert('user_antennes', ['user_id' => $id, 'antenne_id' => $aid, 'valid_from' => '2000-01-01 00:00:00']);
        }
        return $this->db->one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    protected function roleUuid(string $code): string
    {
        return (string) $this->db->value('SELECT uuid FROM roles WHERE code = ?', [$code]);
    }
}
