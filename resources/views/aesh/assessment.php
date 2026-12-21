<?php /** @var App\Core\View $v */ ?>
<div class="card mb-3"><div class="card-body"><a href="/aesh/cohorts/<?= e($x['cohort_uuid']) ?>"><?= e($x['cohort_name']) ?></a> · <?= e($x['title'] . ' · ' . fr_day($x['assess_date']) . ' · sur ' . $x['max_score'] . ' · coefficient ' . $x['weight']) ?></div></div>
<form method="post" action="/aesh/assessments/<?= e($x['uuid']) ?>/grades"><?= $v->csrfField() ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Apprenant</th><th>Note (sur <?= e((string) $x['max_score']) ?>)</th></tr></thead><tbody>
  <?php foreach ($rows as $g): ?><tr><td><?= e($g['last_name'] . ' ' . $g['first_name']) ?></td>
    <td><input class="form-control w-auto" name="score[<?= e($g['uuid']) ?>]" inputmode="decimal" value="<?= e($g['score'] === null ? '' : number_format((int) $g['score'] / 100, 2, ',', '')) ?>" aria-label="Note de <?= e($g['first_name'] . ' ' . $g['last_name']) ?>"<?= $canTeach && $g['result_validated_at'] === null ? '' : ' disabled' ?>></td></tr><?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="2" class="text-center text-muted">Aucun apprenant admis.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canTeach && $rows !== []): ?><button class="btn btn-ec" type="submit">Enregistrer les notes</button><?php endif; ?>
</form>
