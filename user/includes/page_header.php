<section class="content-card page-title-card">
    <div class="card-header">
        <div>
            <h2><?= e($moduleTitle) ?></h2>
            <p><?= e($moduleDescription) ?></p>
        </div>
        <span class="badge-role">
            <?= $activePeriod
                ? 'Periode ' . e($activePeriod['tahun'])
                : 'Belum ada periode aktif' ?>
        </span>
    </div>
</section>
