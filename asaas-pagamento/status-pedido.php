<?php
/**
 * Consulta o status de um pedido do usuário logado.
 * Se ainda estiver pendente, pergunta ao Asaas; quando o Pix for recebido,
 * ativa o plano na hora (não depende só do webhook).
 */
require_once __DIR__ . '/asaas.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responderJson(405, ['erro' => 'Método não permitido.']);
}
$usuarioId = usuarioLogadoId();
$pedidoId = filter_input(INPUT_GET, 'pedido', FILTER_VALIDATE_INT);
if (!$pedidoId) {
    responderJson(422, ['erro' => 'Pedido inválido.']);
}

try {
    $db = afdeDb();
    asaasGarantirSchema($db);
    $st = $db->prepare('SELECT id, status, asaas_payment_id FROM pedidos WHERE id = ? AND usuario_id = ? LIMIT 1');
    $st->execute([$pedidoId, $usuarioId]);
    $pedido = $st->fetch(PDO::FETCH_ASSOC);
    if (!$pedido) {
        responderJson(404, ['erro' => 'Pedido não encontrado.']);
    }

    $status = (string) $pedido['status'];
    if ($status === 'pendente' && !empty($pedido['asaas_payment_id'])) {
        try {
            $pagamento = asaasRequest('GET', '/payments/' . rawurlencode((string) $pedido['asaas_payment_id']));
            $statusAsaas = (string) ($pagamento['status'] ?? '');
            if (in_array($statusAsaas, ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'], true)) {
                $resultado = afdeConfirmarPagamento($db, (string) $pedido['asaas_payment_id'], (float) ($pagamento['value'] ?? 0));
                if (in_array($resultado, ['ok', 'already_processed'], true)) {
                    $status = 'pago';
                }
            } elseif ($statusAsaas === 'OVERDUE') {
                $db->prepare("UPDATE pedidos SET status = 'vencido' WHERE id = ? AND status = 'pendente'")->execute([$pedido['id']]);
                $status = 'vencido';
            }
        } catch (Throwable $e) {
            // Falha momentânea na consulta: mantém "pendente" e tenta de novo na próxima verificação.
            error_log('[status-pedido] ' . $e->getMessage());
        }
    }

    // ?qr=1: a página pede o QR Code de novo quando ele não veio na criação da cobrança.
    $qr = null;
    if ($status === 'pendente' && !empty($pedido['asaas_payment_id']) && filter_input(INPUT_GET, 'qr') === '1') {
        try {
            $dadosQr = buscarQrCodePix((string) $pedido['asaas_payment_id'], 15);
            if (!empty($dadosQr['payload'])) {
                $qr = [
                    'pixCopiaECola' => $dadosQr['payload'],
                    'pixImagem' => isset($dadosQr['encodedImage']) ? 'data:image/png;base64,' . $dadosQr['encodedImage'] : null,
                ];
            }
        } catch (Throwable $e) {
            error_log('[status-pedido] QR Code ainda indisponível: ' . $e->getMessage());
        }
    }

    $plano = afdePlanoUsuario($db, $usuarioId);
    responderJson(200, [
        'ok' => true,
        'status' => $status,
        'plano' => $plano['plano'],
        'expiraEm' => $plano['expira_em'],
        'qr' => $qr,
    ]);
} catch (Throwable $e) {
    error_log('[status-pedido] ' . $e->getMessage());
    responderJson(500, ['erro' => 'Não foi possível consultar o pagamento agora.']);
}
