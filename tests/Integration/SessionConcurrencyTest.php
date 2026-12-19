<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\ClinicalAccess;
use App\Services\Scope;
use App\Services\TherapyService;
use PHPUnit\Framework\TestCase;

/**
 * Deux connexions réelles, données COMMITÉES (nettoyées en tearDown) : prouve que la planification concurrente d'un même
 * professionnel est sérialisée par le verrou de ligne, puis que la seconde demande voit la première.
 */
final class SessionConcurrencyTest extends TestCase
{
    private Database $a;
    private Database $b;
    /** @var array<string,int> */
    private array $ids = [];
    private string $childUuid = '';
    private string $antenneUuid = '';

    private function connect(): Database
    {
        return Database::connect((string) Env::get('DB_HOST'), 3306, (string) Env::get('DB_NAME'), (string) Env::get('DB_USER'), (string) Env::get('DB_PASS'));
    }

    protected function setUp(): void
    {
        $this->a = $this->connect();
        $this->b = $this->connect();
        $now = '2000-01-01 00:00:00';
        $est = (int) $this->a->value('SELECT id FROM establishments LIMIT 1');
        $this->antenneUuid = Uuid::v4();
        $this->ids['antenne'] = $this->a->insert('antennes', ['uuid' => $this->antenneUuid, 'establishment_id' => $est, 'code' => 'CONC_' . bin2hex(random_bytes(3)), 'name' => 'Concurrence', 'is_headquarters' => 0, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->ids['user'] = $this->a->insert('users', ['uuid' => Uuid::v4(), 'email' => 'conc.' . bin2hex(random_bytes(3)) . '@test.local', 'display_name' => 'Thérapeute fictif', 'password_hash' => 'x', 'user_type' => 'STAFF', 'status' => 'ACTIVE', 'must_change_password' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $this->a->execute('INSERT INTO user_roles (user_id, role_id, valid_from) SELECT ?, id, ? FROM roles WHERE code = ?', [$this->ids['user'], $now, 'orthophoniste']);
        $this->a->insert('user_antennes', ['user_id' => $this->ids['user'], 'antenne_id' => $this->ids['antenne'], 'valid_from' => $now]);
        $this->childUuid = Uuid::v4();
        $this->ids['child'] = $this->a->insert('children', ['uuid' => $this->childUuid, 'matricule' => 'EC-CONC-' . bin2hex(random_bytes(2)), 'last_name' => 'CONC', 'first_name' => 'Fictif', 'birth_date' => '2017-01-01', 'sex' => 'M', 'status' => 'INSCRIT', 'current_antenne_id' => $this->ids['antenne'], 'created_at' => $now, 'updated_at' => $now]);
        $this->a->insert('child_care_team', ['uuid' => Uuid::v4(), 'child_id' => $this->ids['child'], 'user_id' => $this->ids['user'], 'role_in_care' => 'ORTHOPHONISTE', 'valid_from' => $now, 'active_key' => 1, 'added_by' => $this->ids['user']]);
    }

    protected function tearDown(): void
    {
        foreach ([$this->a, $this->b] as $db) {
            if ($db->pdo()->inTransaction()) {
                $db->pdo()->rollBack();
            }
        }
        $c = $this->a;
        $c->execute('SET FOREIGN_KEY_CHECKS = 0');
        $c->execute('DELETE FROM session_participants WHERE child_id = ?', [$this->ids['child']]);
        $c->execute('DELETE FROM therapy_sessions WHERE therapist_id = ?', [$this->ids['user']]);
        $c->execute('DELETE FROM audit_logs WHERE user_id = ?', [$this->ids['user']]);
        $c->execute('DELETE FROM child_care_team WHERE child_id = ?', [$this->ids['child']]);
        $c->execute('DELETE FROM children WHERE id = ?', [$this->ids['child']]);
        $c->execute('DELETE FROM user_antennes WHERE user_id = ?', [$this->ids['user']]);
        $c->execute('DELETE FROM user_roles WHERE user_id = ?', [$this->ids['user']]);
        $c->execute('DELETE FROM users WHERE id = ?', [$this->ids['user']]);
        $c->execute('DELETE FROM antennes WHERE id = ?', [$this->ids['antenne']]);
        $c->execute('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function service(Database $db): TherapyService
    {
        $ac = new AccessControl($db);
        return new TherapyService($db, $ac, new ClinicalAccess($db, new \App\Repositories\ChildRepository($db)), new AuditLogger($db), new \App\Services\PlanningGuard($db));
    }

    /** @return array<string,mixed> */
    private function data(): array
    {
        return ['antenne' => $this->antenneUuid, 'specialty' => 'ORTHOPHONIE', 'kind' => 'INDIVIDUELLE', 'starts_at' => '2026-04-06T10:00', 'ends_at' => '2026-04-06T10:30', 'children' => [$this->childUuid]];
    }

    public function testConcurrentSchedulingIsSerializedThenDetected(): void
    {
        $actor = new Actor($this->ids['user'], (new AccessControl($this->a))->permissionsFor($this->ids['user']), Scope::of([$this->ids['antenne']]));
        $req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.0.0.1']);

        // Connexion A : une planification est « en vol » (verrou sur le professionnel, séance insérée, pas encore validée).
        $this->a->pdo()->beginTransaction();
        $this->a->one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$this->ids['user']]);
        $this->a->insert('therapy_sessions', ['uuid' => Uuid::v4(), 'antenne_id' => $this->ids['antenne'], 'therapist_id' => $this->ids['user'], 'specialty' => 'ORTHOPHONIE', 'kind' => 'INDIVIDUELLE', 'starts_at' => '2026-04-06 10:00:00', 'ends_at' => '2026-04-06 10:30:00', 'status' => 'PLANIFIEE', 'created_by' => $this->ids['user'], 'created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00']);

        // Connexion B : la même demande BLOQUE sur le verrou (délai court => exception de verrou), elle ne passe pas à côté.
        $this->b->execute('SET SESSION innodb_lock_wait_timeout = 1');
        $blocked = false;
        try {
            $this->service($this->b)->schedule($actor, $this->data(), $req);
        } catch (\PDOException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'la 2e planification doit attendre le verrou de la 1re');

        // A valide ; B réessaie : elle voit la séance validée et refuse le chevauchement.
        $this->a->pdo()->commit();
        $this->expectException(ValidationException::class);
        $this->service($this->b)->schedule($actor, $this->data(), $req);
    }
}
