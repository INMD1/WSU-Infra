<?php
declare(strict_types=1);

/**
 * 일반 사용자용 활성 서버 목록 페이지.
 * 이름을 잊었을 때 이 서비스로 생성되어 현재 살아 있는 VM을 찾을 수 있습니다.
 */
require __DIR__ . '/../src/bootstrap.php';

vms()->maybeTick();

$rows = Db::all(
    "SELECT name, vmid, node, ip, state, created_at, expires_at
     FROM vms
     WHERE state <> 'deleted'
     ORDER BY created_at DESC"
);

page_head('활성 서버 목록 — WSU Server', [
    'nav' => [
        ['href' => url('servers.php'), 'label' => '서버 목록'],
        ['href' => url('index.php#open'), 'label' => '내 서버 열기'],
        ['href' => url('admin/'), 'label' => '관리자'],
    ],
]);
?>
<section class="container section" style="padding-top:56px">
  <div class="row-between" style="align-items:flex-end">
    <div>
      <span class="badge badge-outline">활성 <?= count($rows) ?>대</span>
      <h1 class="h1" style="margin-top:16px">활성 서버 목록.</h1>
      <p class="muted body-sm" style="margin-top:8px">현재 생성되어 운영 중인 서버 목록입니다. 이름을 잊었다면 아래에서 찾아 접속할 수 있습니다.</p>
    </div>
    <?php if ($rows): ?>
      <div style="width:100%;max-width:260px">
        <input class="input input-sm" id="filter" type="search" placeholder="이름 · IP · VMID 검색" aria-label="서버 검색" autocomplete="off">
      </div>
    <?php endif; ?>
  </div>

  <div class="card" style="margin-top:24px">
    <?php if (!$rows): ?>
      <div class="empty">
        <p class="muted">현재 활성화된 서버가 없습니다.</p>
        <a class="btn btn-primary btn-sm" style="margin-top:16px" href="<?= h(url('index.php')) ?>">새 서버 만들기</a>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>이름</th>
              <th>상태</th>
              <th>IP</th>
              <th>VMID · 노드</th>
              <th>생성 시각</th>
              <th>남은 시간</th>
              <th style="text-align:right">접속</th>
            </tr>
          </thead>
          <tbody id="server-rows">
          <?php foreach ($rows as $r):
              $state = (string)$r['state'];
              $busy = in_array($state, ['creating', 'resizing', 'starting', 'deleting', 'destroying'], true);
              $dot = $state === 'ready' ? 'dot-on' : ($busy ? 'dot-busy' : 'dot-err');
              $permanent = $r['expires_at'] === null;
              $searchKey = strtolower($r['name'] . ' ' . ($r['ip'] ?? '') . ' ' . $r['vmid'] . ' ' . $r['node']);
              ?>
            <tr data-search="<?= h($searchKey) ?>">
              <td>
                <a class="cell-name" href="<?= h(vm_url($r['name'])) ?>"><?= h($r['name']) ?></a>
              </td>
              <td>
                <span class="badge <?= $state === 'ready' ? 'badge-ink' : '' ?>">
                  <span class="dot <?= $dot ?>"></span><?= h(state_label($state)) ?>
                </span>
              </td>
              <td class="mono"><?= !empty($r['ip']) ? h($r['ip']) : '<span class="muted">—</span>' ?></td>
              <td class="num"><?= (int)$r['vmid'] ?> · <?= h($r['node']) ?></td>
              <td class="num"><?= h(fmt_time((int)$r['created_at'])) ?></td>
              <td class="num">
                <?php if ($permanent): ?>
                  <span class="badge badge-ink">영구</span>
                <?php else: ?>
                  <?= h(fmt_remaining((int)$r['expires_at'])) ?>
                <?php endif; ?>
              </td>
              <td style="text-align:right">
                <a class="btn btn-soft btn-xs" href="<?= h(vm_url($r['name'])) ?>">열기</a>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="empty" id="filter-empty" hidden>
        <p class="muted">검색 결과가 없습니다.</p>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($rows): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const input = document.getElementById('filter');
  const rows = Array.from(document.querySelectorAll('#server-rows tr'));
  const empty = document.getElementById('filter-empty');
  input.addEventListener('input', () => {
    const q = input.value.trim().toLowerCase();
    let shown = 0;
    for (const tr of rows) {
      const match = !q || tr.dataset.search.includes(q);
      tr.hidden = !match;
      if (match) shown++;
    }
    empty.hidden = shown > 0;
  });
});
</script>
<?php endif; ?>
<?php page_foot();
