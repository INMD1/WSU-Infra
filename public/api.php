<?php
declare(strict_types=1);

/**
 * 사용자용 JSON API. 회원가입이 없으므로 "서버 이름"이 곧 접근 키입니다.
 *
 *   POST create  name=...                → 새 VM 생성 (선택: cpu_cores, mem_gb, disk_gb)
 *   GET  status  name=...                → 상태 + 상세 정보 (상태 전이도 함께 진행)
 *   POST power   name=... op=start|...   → 전원 제어
 *   POST resize  name=...                → 사양 변경 (cpu_cores, mem_gb, disk_gb)
 *   POST delete  name=...                → 임시 VM 삭제
 *   POST vnc     name=...                → noVNC 접속용 일회성 티켓
 */
require __DIR__ . '/../src/bootstrap.php';

$action = (string)($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    require_same_origin();
}

/** 이름으로 VM을 찾고, 만료됐으면 삭제를 시작 */
function load_vm(): array
{
    $name = (string)($_REQUEST['name'] ?? '');
    $vm = $name !== '' ? VmService::findByName($name) : null;
    if (!$vm) {
        json_out(['error' => '서버를 찾을 수 없습니다. 이름을 확인하거나, 대여 기간이 끝나 삭제되었을 수 있습니다.'], 404);
    }
    if (VmService::isExpired($vm)) {
        $vm = vms()->requestDelete($vm);
    }
    return $vm;
}

/** 선택 정수 파라미터 파싱 (비어 있으면 null) */
function post_opt_int(string $key, string $label): ?int
{
    $raw = trim((string)($_POST[$key] ?? ''));
    if ($raw === '') {
        return null;
    }
    if (!ctype_digit($raw)) {
        throw new UserError("{$label}은(는) 정수로 입력해 주세요.");
    }
    return (int)$raw;
}

try {
    switch ($action) {
        case 'create':
            if ($method !== 'POST') {
                json_out(['error' => 'POST 만 허용됩니다.'], 405);
            }
            $cpuCores = post_opt_int('cpu_cores', 'vCPU');
            $memGb = post_opt_int('mem_gb', '메모리');
            $diskGb = post_opt_int('disk_gb', '디스크 용량');
            $permCode = (string)($_POST['permanent_code'] ?? '');
            $vm = vms()->create((string)($_POST['name'] ?? ''), client_ip(), $diskGb, $cpuCores, $memGb, $permCode);
            json_out(['vm' => vm_public(vms()->advance($vm))]);

        case 'status':
            vms()->maybeTick();
            $vm = vms()->advance(load_vm());
            $out = ['vm' => vm_public($vm), 'now' => time()];
            if ($vm['state'] === 'ready') {
                try {
                    $out['info'] = vms()->details($vm);
                } catch (ProxmoxException $e) {
                    $out['info_error'] = $e->getMessage();
                }
            }
            json_out($out);

        case 'power':
            if ($method !== 'POST') {
                json_out(['error' => 'POST 만 허용됩니다.'], 405);
            }
            $vm = load_vm();
            vms()->power($vm, (string)($_POST['op'] ?? ''));
            json_out(['ok' => true]);

        case 'resize':
            if ($method !== 'POST') {
                json_out(['error' => 'POST 만 허용됩니다.'], 405);
            }
            $vm = load_vm();
            $res = vms()->resize(
                $vm,
                post_opt_int('cpu_cores', 'vCPU'),
                post_opt_int('mem_gb', '메모리'),
                post_opt_int('disk_gb', '디스크 용량')
            );
            json_out(['ok' => true] + $res);

        case 'delete':
            if ($method !== 'POST') {
                json_out(['error' => 'POST 만 허용됩니다.'], 405);
            }
            $vm = load_vm();
            if ($vm['expires_at'] === null) {
                throw new UserError('영구 서버는 관리자만 삭제할 수 있습니다.');
            }
            $vm = vms()->requestDelete($vm);
            json_out(['vm' => vm_public($vm)]);

        case 'vnc':
            if ($method !== 'POST') {
                json_out(['error' => 'POST 만 허용됩니다.'], 405);
            }
            $vm = load_vm();
            if ($vm['state'] !== 'ready') {
                throw new UserError('서버가 아직 준비되지 않았습니다.');
            }
            $t = proxmox()->vncProxy($vm['node'], (int)$vm['vmid']);
            $path = rtrim((string)config('vnc_ws_path', '/pve-ws'), '/')
                . '/nodes/' . rawurlencode($vm['node']) . '/qemu/' . (int)$vm['vmid'] . '/vncwebsocket'
                . '?port=' . (int)$t['port'] . '&vncticket=' . rawurlencode((string)$t['ticket']);
            json_out(['path' => $path, 'password' => (string)$t['ticket']]);

        default:
            json_out(['error' => '알 수 없는 요청입니다.'], 400);
    }
} catch (UserError $e) {
    json_out(['error' => $e->getMessage()], 422);
} catch (ProxmoxException $e) {
    error_log('[vmrental] ' . $e->getMessage());
    json_out(['error' => 'Proxmox 서버와 통신하지 못했습니다. 잠시 후 다시 시도해 주세요.'], 502);
} catch (Throwable $e) {
    error_log('[vmrental] ' . $e);
    json_out(['error' => '서버 내부 오류가 발생했습니다.'], 500);
}
