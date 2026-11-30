<?php
/**
 * Funções de planos/pedidos compartilhadas entre cobrança, consulta de status e webhook.
 * Não inicia sessão (o webhook é chamado pelo servidor do Asaas, sem cookie).
 */
require_once __DIR__ . '/../conexao.php';

/** Cria as tabelas/colunas de pagamento se ainda não existirem (idempotente). */
function asaasGarantirSchema(PDO $db): void
{
    static $pronto = false;
    if ($pronto) {
        return;
    }
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS clientes_asaas (
            usuario_id INT NOT NULL,
            asaas_customer_id VARCHAR(50) NOT NULL,
            PRIMARY KEY (usuario_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS pedidos (
            id INT NOT NULL AUTO_INCREMENT,
            usuario_id INT NOT NULL,
            plano VARCHAR(20) NOT NULL,
            valor DECIMAL(10,2) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pendente',
            asaas_payment_id VARCHAR(50) DEFAULT NULL,
            invoice_url VARCHAR(255) DEFAULT NULL,
            pago_em DATETIME DEFAULT NULL,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_pedidos_usuario (usuario_id),
            KEY idx_pedidos_pagamento (asaas_payment_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        $colunas = [
            'plano_atual' => "ALTER TABLE usuarios ADD COLUMN plano_atual VARCHAR(20) NOT NULL DEFAULT 'gratuito'",
            'plano_expira_em' => 'ALTER TABLE usuarios ADD COLUMN plano_expira_em DATETIME NULL DEFAULT NULL',
        ];
        $check = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = ?");
        foreach ($colunas as $coluna => $sql) {
            $check->execute([$coluna]);
            if (!(int) $check->fetchColumn()) {
                $db->exec($sql);
            }
        }
        $pronto = true;
    } catch (Throwable $e) {
        error_log('[asaas-schema] ' . $e->getMessage());
    }
}

/** "pro_mensal" / "premium_pro_anual" → premium_pro; "premium_*" → premium. */
function afdePlanoAtivoDoPedido(string $planoPedido): string
{
    return (str_starts_with($planoPedido, 'pro_') || str_starts_with($planoPedido, 'premium_pro_'))
        ? 'premium_pro'
        : 'premium';
}

function afdeDiasDoPedido(string $planoPedido): int
{
    return str_ends_with($planoPedido, '_anual') ? 365 : 30;
}

/**
 * Marca o pedido como pago e ativa/estende o plano do usuário.
 * Idempotente: se o pedido já estiver pago, não faz nada.
 * Retorna 'ok', 'already_processed', 'order_not_found' ou 'amount_mismatch'.
 */
function afdeConfirmarPagamento(PDO $db, string $asaasPaymentId, float $valorPago): string
{
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT id, usuario_id, plano, valor, status FROM pedidos WHERE asaas_payment_id = ? FOR UPDATE');
        $st->execute([$asaasPaymentId]);
        $pedido = $st->fetch(PDO::FETCH_ASSOC);
        if (!$pedido) {
            $db->rollBack();
            return 'order_not_found';
        }
        if ($pedido['status'] === 'pago') {
            $db->commit();
            return 'already_processed';
        }
        if (abs($valorPago - (float) $pedido['valor']) > 0.01) {
            $db->rollBack();
            error_log("[asaas] Valor divergente no pedido {$pedido['id']}: esperado {$pedido['valor']}, recebido $valorPago");
            return 'amount_mismatch';
        }

        $db->prepare("UPDATE pedidos SET status = 'pago', pago_em = NOW() WHERE id = ?")->execute([$pedido['id']]);

        $dias = afdeDiasDoPedido((string) $pedido['plano']);
        $novoPlano = afdePlanoAtivoDoPedido((string) $pedido['plano']);
        // Pro nunca é rebaixado para Premium enquanto ainda estiver válido.
        $db->prepare(
            "UPDATE usuarios
                SET plano_atual = CASE
                        WHEN plano_atual = 'premium_pro' AND plano_expira_em > NOW() THEN 'premium_pro'
                        ELSE ?
                    END,
                    plano_expira_em = DATE_ADD(GREATEST(COALESCE(plano_expira_em, NOW()), NOW()), INTERVAL " . (int) $dias . " DAY)
              WHERE id = ?"
        )->execute([$novoPlano, $pedido['usuario_id']]);

        $db->commit();
        return 'ok';
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/** Plano vigente do usuário, já considerando a data de expiração. */
function afdePlanoUsuario(PDO $db, int $usuarioId): array
{
    asaasGarantirSchema($db);
    try {
        $st = $db->prepare('SELECT plano_atual, plano_expira_em FROM usuarios WHERE id = ? LIMIT 1');
        $st->execute([$usuarioId]);
        $linha = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        error_log('[asaas-plano] ' . $e->getMessage());
        $linha = [];
    }
    $plano = (string) ($linha['plano_atual'] ?? 'gratuito');
    $expira = $linha['plano_expira_em'] ?? null;
    if ($plano !== 'gratuito' && ($expira === null || strtotime((string) $expira) <= time())) {
        $plano = 'gratuito';
        $expira = null;
    }
    return ['plano' => $plano, 'expira_em' => $expira];
}
