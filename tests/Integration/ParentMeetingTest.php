<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\Ops\DemoSeeder;
use Tests\TestCase;

/** Réunion collective des parents, sur les données d'exemple fictives. */
final class ParentMeetingTest extends TestCase
{
    public function testCollectiveMeetingIsNotifiedAnsweredAndScoped(): void
    {
        $this->makeAntenne('PM_A');
        $root = $this->makeUser('root@pm.local', ['super_admin'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        (new DemoSeeder($this->db, $this->client()->app->c))->run('root@pm.local');
        $this->db->execute("UPDATE users SET must_change_password = 0");
        $antenne = (string) $this->db->value('SELECT a.uuid FROM antennes a JOIN children c ON c.current_antenne_id = a.id LIMIT 1');
        $parent = $this->db->one("SELECT * FROM users WHERE email = 'parent1.demo@example.test'");
        $child = (string) $this->db->value('SELECT c.uuid FROM children c JOIN child_guardians cg ON cg.child_id = c.id JOIN guardians g ON g.id = cg.guardian_id WHERE g.user_id = ? LIMIT 1', [$parent['id']]);
        $day = gmdate('Y-m-d', strtotime('+10 days'));
        $form = ['antenne' => $antenne, 'group' => '', 'title' => 'Réunion générale', 'location' => 'Grande salle', 'description' => 'Ordre du jour : la rentrée.', 'starts_at' => $day . 'T16:00', 'ends_at' => $day . 'T18:00'];

        $secretary = $this->db->one("SELECT * FROM users WHERE email = 'educ.demo@example.test'");
        $this->assertSame(403, $this->client()->loginAs($secretary)->post('/planning/meetings', $form)->status, 'sans appointments.manage');
        $admin = $this->client()->loginAs($root);
        $this->assertSame(200, $admin->get('/planning/meetings')->status);
        $this->assertSame(422, $admin->post('/planning/meetings', ['starts_at' => '2020-01-01T10:00', 'ends_at' => '2020-01-01T11:00'] + $form)->status);
        $r = $admin->post('/planning/meetings', $form);
        $this->assertSame(302, $r->status);
        $uuid = basename((string) $r->headers['Location']);
        $this->assertSame(3, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE channel = 'PORTAL' AND subject = 'Réunion des parents'"), 'les trois parents avec compte');

        $p = $this->client()->loginAs($parent);
        $url = "/portal/children/$child/appointments";
        $this->assertStringContainsString('Réunion générale', $p->get($url)->body);
        $this->assertSame(302, $p->post("/portal/children/$child/meetings/$uuid", ['response' => 'OUI'])->status);
        $p->post("/portal/children/$child/meetings/$uuid", ['response' => 'NON']);
        $this->assertSame('NON', $this->db->value('SELECT response FROM parent_meeting_responses'));
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM parent_meeting_responses'));
        $show = $admin->get("/planning/meetings/$uuid");
        $this->assertStringContainsString('Je ne viendrai pas', $show->body);
        $this->assertStringContainsString('sans compte', $show->body);
        // un parent ne répond pas pour l'enfant d'un autre
        $other = (string) $this->db->value('SELECT uuid FROM children WHERE uuid <> ? ORDER BY id DESC LIMIT 1', [$child]);
        $this->assertSame(404, $p->post("/portal/children/$other/meetings/$uuid", ['response' => 'OUI'])->status);

        // réunion d'une classe : invisible pour un enfant d'une autre classe
        $mine = (int) $this->db->value('SELECT e.class_group_id FROM enrollments e JOIN children c ON c.id = e.child_id WHERE c.uuid = ?', [$child]);
        $otherGroup = (string) $this->db->value('SELECT uuid FROM classes_groups WHERE id <> ? LIMIT 1', [$mine]);
        $r2 = $admin->post('/planning/meetings', ['group' => $otherGroup, 'title' => 'Réunion autre classe'] + $form);
        $u2 = basename((string) $r2->headers['Location']);
        $this->assertStringNotContainsString('Réunion autre classe', $p->get($url)->body);
        $this->assertSame(404, $p->post("/portal/children/$child/meetings/$u2", ['response' => 'OUI'])->status);

        $admin->post("/planning/meetings/$uuid/cancel", []);
        $this->assertSame('ANNULEE', $this->db->value('SELECT status FROM parent_meetings WHERE uuid = ?', [$uuid]));
        $p->post("/portal/children/$child/meetings/$uuid", ['response' => 'OUI']);
        $this->assertSame('NON', $this->db->value('SELECT response FROM parent_meeting_responses'), 'réponses closes');
    }
}
