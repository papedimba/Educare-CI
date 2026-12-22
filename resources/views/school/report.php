<?php $u = '/school/groups/' . $rep['group']['uuid'] . '/reports/' . $rep['child']['uuid']; $locked = $rep['status'] === 'VALIDE'; ?>
<a class="btn btn-link ps-0 no-print" href="/school/groups/<?= e($rep['group']['uuid']) ?>/reports?period=<?= e($rep['period']) ?>">← Bulletins</a>
<p class="text-muted"><?= e($rep['child']['matricule']) ?> · <?= e($rep['group']['name'] . ' — ' . $rep['group']['year_label']) ?> · <?= e($periods[$rep['period']]) ?>
  <?= $locked ? '<span class="badge text-bg-success">Validé</span>' : '<span class="badge text-bg-secondary">Brouillon</span>' ?><?= $rep['published_at'] ? ' <span class="badge text-bg-warning">Publié aux parents</span>' : '' ?></p>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br><?= e($rep['group']['name'] . ' — ' . $rep['group']['year_label'] . ' — ' . $periods[$rep['period']]) ?></div></div>
<div class="table-responsive"><table class="table"><thead><tr><th>Matière</th><th>Note /20</th><th>Appréciation</th></tr></thead><tbody>
<?php foreach ($rep['grades'] as $gr): ?><tr><td><?= e($gr['subject']) ?></td><td><?= e($gr['score'] === '' ? '—' : $gr['score']) ?></td><td><?= e($gr['comment']) ?></td></tr><?php endforeach; ?>
<?php if ($rep['grades'] === []): ?><tr><td colspan="3" class="text-center text-muted">Aucune note pour cette période.</td></tr><?php endif; ?></tbody></table></div>
<?php if ($rep['average'] !== ''): ?><p><strong>Moyenne : <?= e($rep['average']) ?> / 20</strong> <span class="small text-muted">(sans coefficient)</span></p><?php endif; ?>
<p class="small text-muted no-print">À la publication, les parents voient les notes, les commentaires par matière, la moyenne et l'appréciation générale.</p>
<div class="print-only mb-3"><h2 class="h6">Appréciation générale</h2><p class="pre-wrap"><?= e($rep['appreciation'] !== '' ? $rep['appreciation'] : '—') ?></p></div>
<form method="post" action="<?= e($u) ?>" class="mb-3 no-print"><?= $v->csrfField() ?><input type="hidden" name="period" value="<?= e($rep['period']) ?>">
  <label class="form-label" for="appreciation">Appréciation générale</label><textarea class="form-control" id="appreciation" name="appreciation" rows="4" maxlength="3000"<?= $locked || !$rep['canGrade'] ? ' disabled' : '' ?>><?= e($rep['appreciation']) ?></textarea>
  <?php if (!$locked && $rep['canGrade']): ?><button class="btn btn-outline-secondary mt-2" type="submit">Enregistrer l'appréciation</button><?php endif; ?></form>
<div class="d-flex flex-wrap gap-2 no-print">
<?php if (!$locked && $canValidate): ?><form method="post" action="<?= e($u) ?>/validate" data-confirm="Valider ce bulletin ? Les notes seront verrouillées."><?= $v->csrfField() ?><input type="hidden" name="period" value="<?= e($rep['period']) ?>"><button class="btn btn-ec" type="submit">Valider le bulletin</button></form><?php endif; ?>
<?php if ($locked && $canPublish): $pub = $rep['published_at'] !== null; ?>
<form method="post" action="<?= e($u) ?>/publish" class="d-flex gap-2 w-100" data-confirm="<?= $pub ? 'Retirer la publication aux parents ?' : 'Publier ce bulletin aux parents ? Cet acte est journalisé.' ?>"><?= $v->csrfField() ?><input type="hidden" name="period" value="<?= e($rep['period']) ?>"><input type="hidden" name="publish" value="<?= $pub ? '0' : '1' ?>">
  <input class="form-control" name="reason" required minlength="5" maxlength="255" placeholder="Motif du <?= $pub ? 'retrait' : 'partage' ?>" aria-label="Motif"><button class="btn btn-<?= $pub ? 'outline-secondary' : 'outline-warning' ?>" type="submit"><?= $pub ? 'Retirer la publication' : 'Publier aux parents' ?></button></form><?php endif; ?>
</div>
<div class="print-only print-signatures"><div>Le directeur<br><span>Signature et cachet</span></div><div>L'enseignant<br><span>Signature</span></div><p class="small">Document édité le <?= e(fr_date(gmdate('Y-m-d H:i:s'))) ?>.</p></div>
