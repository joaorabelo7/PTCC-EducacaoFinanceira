<?php

require_once __DIR__ . '/../back-end/seguranca.php';
require_once __DIR__ . '/planos-helper.php';

header('Content-Type: application/json; charset=utf-8');

/* ------------------------------------------------------------------
 * 1) Autenticação do webhook
 * O Asaas envia o token configurado no painel no header
 * "asaas-access-token". Sem token configurado no .env, recusa tudo.
 * ---------------------------------------------------------------- */
$tokenEsperado = afdeConfig('ASAAS_WEBHOOK_TOKEN', '');
$tokenRecebido = $_SERVER['HTTP_ASAAS_ACCESS_TOKEN'] ?? '';
$apiKey = afdeConfig('ASAAS_API_KEY', '');
$tokenWebhookConfigurado = strlen($tokenEsperado) >= 32
    && strlen($tokenEsperado) <= 255
    && preg_match('/\\s/', $tokenEsperado) !== 1
    && ($apiKey === '' || !hash_equals($apiKey, $tokenEsperado));

if (!$tokenWebhookConfigurado || !hash_equals($tokenEsperado, $tokenRecebido)) {
    error_log('[webhooks-asaas] Requisição recusada: token de webhook ausente/inválido.');
    http_response_code(401);
    echo json_encode(['status' => 'unauthorized']);
    exit;
}

/* ------------------------------------------------------------------
 * 2) Leitura do evento
 * ---------------------------------------------------------------- */
$dados = json_decode(file_get_contents('php://input'), true);

if (!is_array($dados)) {
    http_response_code(400);
    echo json_encode(['status' => 'invalid_payload']);
    exit;
}

$evento    = (string) ($dados['event'] ?? '');
$pagamento = is_array($dados['payment'] ?? null) ? $dados['payment'] : [];
$idPagamento = (string) ($pagamento['id'] ?? '');

if ($evento === '' || $idPagamento === '') {
    // Evento sem pagamento (ex.: outros tipos). Responde 200 para não travar a fila.
    http_response_code(200);
    echo json_encode(['status' => 'ignored']);
    exit;
}

/* ------------------------------------------------------------------
 * 3) Mapeia o evento para o status do pedido
 * ---------------------------------------------------------------- */
$statusPorEvento = [
    'PAYMENT_RECEIVED'  => 'pago',       // Pix e boleto recebidos
    'PAYMENT_CONFIRMED' => 'confirmado',       // cartão confirmado
    'PAYMENT_OVERDUE'   => 'vencido',
    'PAYMENT_DELETED'   => 'cancelado',
    'PAYMENT_REFUNDED'  => 'reembolsado',
];

if (!isset($statusPorEvento[$evento])) {
    http_response_code(200);
    echo json_encode(['status' => 'ignored']);
    exit;
}

$novoStatus = $statusPorEvento[$evento];

/* ------------------------------------------------------------------
 * 4) Atualiza o pedido no banco
 * ---------------------------------------------------------------- */
try {
    $pdo = afdeDb();
    asaasGarantirSchema($pdo);

    if ($novoStatus === 'pago' || $novoStatus === 'confirmado') {
        // Pix/boleto recebido ou cartão confirmado: ativa o plano (idempotente, confere valor).
        $resultado = afdeConfirmarPagamento($pdo, $idPagamento, (float) ($pagamento['value'] ?? 0));
        if ($resultado === 'order_not_found') {
            error_log("[webhooks-asaas] Pedido não encontrado para o pagamento $idPagamento");
        }
        http_response_code(200);
        echo json_encode(['status' => $resultado]);
        exit;
    }

    $pdo->beginTransaction();

    // Trava a linha do pedido para evitar processamento duplicado
    $st = $pdo->prepare(
        'SELECT id, usuario_id, plano, valor, status
           FROM pedidos
          WHERE asaas_payment_id = ?
          FOR UPDATE'
    );
    $st->execute([$idPagamento]);
    $pedido = $st->fetch();

    if (!$pedido) {
        $pdo->rollBack();
        error_log("[webhooks-asaas] Pedido não encontrado para o pagamento $idPagamento");
        http_response_code(200); // 200 para o Asaas não ficar reenviando
        echo json_encode(['status' => 'order_not_found']);
        exit;
    }

    {
        // Nunca rebaixa um pedido já pago, exceto em reembolso
        if ($pedido['status'] === 'pago' && $novoStatus !== 'reembolsado') {
            $pdo->commit();
            http_response_code(200);
            echo json_encode(['status' => 'ignored']);
            exit;
        }

        $up = $pdo->prepare('UPDATE pedidos SET status = ? WHERE id = ?');
        $up->execute([$novoStatus, $pedido['id']]);

        if ($novoStatus === 'reembolsado') {
            $pdo->prepare('SELECT id FROM usuarios WHERE id = ? FOR UPDATE')->execute([$pedido['usuario_id']]);
            $stAtivos = $pdo->prepare(
                "SELECT plano, pago_em FROM pedidos
                  WHERE usuario_id = ? AND status = 'pago' AND pago_em IS NOT NULL
                  ORDER BY pago_em ASC, id ASC"
            );
            $stAtivos->execute([$pedido['usuario_id']]);
            $agora = new DateTimeImmutable();
            $expiraEm = null;
            $planoAtivo = 'gratuito';
            foreach ($stAtivos->fetchAll() as $pedidoPago) {
                $pagoEm = new DateTimeImmutable((string) $pedidoPago['pago_em']);
                $inicio = $expiraEm !== null && $expiraEm > $pagoEm ? $expiraEm : $pagoEm;
                $dias = afdeDiasDoPedido((string) $pedidoPago['plano']);
                $expiraEm = $inicio->modify('+' . $dias . ' days');
                if ($expiraEm > $agora) {
                    $planoAtivo = afdePlanoAtivoDoPedido((string) $pedidoPago['plano']);
                }
            }
            if ($expiraEm === null || $expiraEm <= $agora) {
                $expiraEm = null;
                $planoAtivo = 'gratuito';
            }
            $pdo->prepare('UPDATE usuarios SET plano_atual = ?, plano_expira_em = ? WHERE id = ?')
                ->execute([$planoAtivo, $expiraEm?->format('Y-m-d H:i:s'), $pedido['usuario_id']]);
        }    }

    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[webhooks-asaas] Erro ao processar: ' . $e->getMessage());
    http_response_code(500); // 500 faz o Asaas tentar de novo mais tarde
    echo json_encode(['status' => 'error']);
    exit;
}

http_response_code(200);
echo json_encode(['status' => 'ok']);