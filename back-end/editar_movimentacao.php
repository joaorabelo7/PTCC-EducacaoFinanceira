<?php
/*
 * Edição e exclusão de movimentações manuais (usado pelo calendário).
 * POST acao=editar  → id, data, tipo, categoria, valor, descricao
 * POST acao=excluir → id
 * Responde sempre em JSON. Movimentações do Open Finance não passam por aqui:
 * elas vêm do banco e seriam sobrescritas na próxima sincronização.
 */

require_once __DIR__ . '/seguranca.php';
iniciar_sessao_segura();
require_once __DIR__ . '/conexao.php';

header('Content-Type: application/json; charset=utf-8');

function edicaoResposta(array $dados, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function edicaoErro(string $mensagem, int $status = 422): never
{
    edicaoResposta(['sucesso' => false, 'mensagem' => $mensagem], $status);
}

if (!isset($_SESSION['id'])) {
    edicaoErro('Sua sessão expirou. Entre novamente.', 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    edicaoErro('Método não permitido.', 405);
}

// CSRF: aceita o token no corpo (csrf_token) ou no header X-CSRF-Token.
if (!csrf_validar() && !csrf_validar_header()) {
    edicaoErro('Sua sessão expirou ou a requisição é inválida. Recarregue a página e tente novamente.', 403);
}

$usuarioId = (int) $_SESSION['id'];
$acao = (string) ($_POST['acao'] ?? '');
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if (!$id) {
    edicaoErro('Movimentação inválida.');
}

try {
    // Garante que a movimentação existe e pertence ao usuário logado.
    $stmt = $pdo->prepare('SELECT id, data_criacao FROM movimentacoes WHERE id = ? AND usuario_id = ?');
    $stmt->execute([$id, $usuarioId]);
    $atual = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$atual) {
        edicaoErro('Movimentação não encontrada.', 404);
    }

    $fuso = new DateTimeZone('America/Sao_Paulo');
    $dataAnterior = new DateTimeImmutable((string) $atual['data_criacao'], $fuso);

    if ($acao === 'excluir') {
        $stmt = $pdo->prepare('DELETE FROM movimentacoes WHERE id = ? AND usuario_id = ?');
        $stmt->execute([$id, $usuarioId]);
        edicaoResposta(['sucesso' => true, 'data' => $dataAnterior->format('Y-m-d')]);
    }

    if ($acao !== 'editar') {
        edicaoErro('Ação inválida.');
    }

    // ---------- Validação (mesmas regras do lançamento) ----------
    $tipo = trim((string) ($_POST['tipo'] ?? ''));
    $categoria = trim((string) ($_POST['categoria'] ?? ''));
    $descricao = trim((string) ($_POST['descricao'] ?? ''));
    $valorBruto = str_replace(',', '.', (string) ($_POST['valor'] ?? ''));
    $dataInformada = trim((string) ($_POST['data'] ?? ''));

    if (!in_array($tipo, ['entrada', 'saida'], true)) {
        edicaoErro('Tipo de movimentação inválido.');
    }
    if (!is_numeric($valorBruto)) {
        edicaoErro('Informe um valor numérico válido.');
    }
    $valor = round((float) $valorBruto, 2);
    if ($valor <= 0 || $valor > 999999999.99) {
        edicaoErro('O valor informado é inválido.');
    }
    if ($categoria === '' || mb_strlen($categoria) > 100) {
        edicaoErro('Informe uma categoria válida.');
    }
    if (mb_strlen($descricao) > 255) {
        edicaoErro('A descrição é muito longa (máximo 255 caracteres).');
    }

    $agora = new DateTimeImmutable('now', $fuso);
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $dataInformada, $fuso);
    if (!$dia || $dia->format('Y-m-d') !== $dataInformada) {
        edicaoErro('Informe uma data válida.');
    }
    // Qualquer dia é aceito (passado ou futuro), dentro da faixa que o calendário exibe.
    if ($dataInformada < '2000-01-01' || $dataInformada > '2100-12-31') {
        edicaoErro('Escolha uma data entre 2000 e 2100.');
    }

    // Mesmo dia de antes: preserva o horário original.
    // Dia diferente: hoje usa o horário atual; dias anteriores ficam ao meio-dia (igual ao lançamento).
    if ($dataInformada === $dataAnterior->format('Y-m-d')) {
        $novaData = $dataAnterior;
    } elseif ($dataInformada === $agora->format('Y-m-d')) {
        $novaData = $agora;
    } else {
        $novaData = $dia->setTime(12, 0);
    }

    $stmt = $pdo->prepare('
        UPDATE movimentacoes
           SET tipo = ?, categoria = ?, descricao = ?, valor = ?, data_criacao = ?
         WHERE id = ? AND usuario_id = ?
    ');
    $stmt->execute([
        $tipo,
        $categoria,
        $descricao,
        $valor,
        $novaData->format('Y-m-d H:i:s'),
        $id,
        $usuarioId,
    ]);

    edicaoResposta(['sucesso' => true, 'id' => $id, 'data' => $novaData->format('Y-m-d')]);
} catch (PDOException $e) {
    tratar_erro_bd($e, 'editar_movimentacao');
    edicaoErro('Não foi possível salvar a alteração agora.', 500);
}
