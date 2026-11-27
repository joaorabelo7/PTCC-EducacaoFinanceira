<?php

require_once __DIR__ . '/seguranca.php';
iniciar_sessao_segura();
require_once("conexao.php");

if (!isset($_SESSION['id'])) {
    header("Location: ../front-end/login.php");
    exit();
}

// CSRF: sem o token, outro site poderia lançar movimentações
// financeiras falsas na conta da vítima usando a sessão dela.
csrf_exigir();

$usuario_id = $_SESSION['id'];

// Pedidos feitos via fetch (calendário) recebem JSON; o formulário da carteira continua com redirecionamento.
$respostaJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
function movimentacaoErro(string $mensagem, bool $json): never
{
    if ($json) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['sucesso' => false, 'mensagem' => $mensagem], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo '<script>alert(' . json_encode($mensagem, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '); window.history.back();</script>';
    exit;
}

$tipo = trim((string) ($_POST['tipo'] ?? ''));
$categoria = trim((string) ($_POST['categoria'] ?? ''));
$descricao = trim((string) ($_POST['descricao'] ?? ''));
$valorBruto = (string) ($_POST['valor'] ?? '');

// ===================== VALIDAÇÃO SERVER-SIDE =====================
// Problema: o formulário confiava apenas nas restrições do HTML
// (type="number", required, etc.), que não valem nada quando a
// requisição é enviada diretamente ao endpoint. Sem validar aqui,
// "tipo" poderia vir com qualquer texto (quebrando os relatórios que
// somam entradas/saídas) e "valor" poderia ser negativo, não numérico
// ou absurdamente grande.
if (!in_array($tipo, ['entrada', 'saida'], true)) {
    movimentacaoErro('Tipo de movimentação inválido.', $respostaJson);
}

// Aceita tanto ponto quanto vírgula como separador decimal.
$valorNormalizado = str_replace(',', '.', $valorBruto);
if (!is_numeric($valorNormalizado)) {
    movimentacaoErro('Informe um valor numérico válido.', $respostaJson);
}
$valor = round((float) $valorNormalizado, 2);
if ($valor <= 0 || $valor > 999999999.99) {
    movimentacaoErro('O valor informado é inválido.', $respostaJson);
}

if ($categoria === '' || mb_strlen($categoria) > 100) {
    movimentacaoErro('Informe uma categoria válida.', $respostaJson);
}

if (mb_strlen($descricao) > 255) {
    movimentacaoErro('A descrição é muito longa (máximo 255 caracteres).', $respostaJson);
}

// Data escolhida pelo usuário (AAAA-MM-DD). Não pode ser futura nem anterior à criação da conta.
$fuso = new DateTimeZone('America/Sao_Paulo');
$agora = new DateTimeImmutable('now', $fuso);
$dataMovimentacao = $agora;
$dataInformada = trim((string) ($_POST['data'] ?? ''));
if ($dataInformada !== '') {
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $dataInformada, $fuso);
    if (!$dia || $dia->format('Y-m-d') !== $dataInformada) {
        movimentacaoErro('Informe uma data válida.', $respostaJson);
    }
    if ($dia > $agora) {
        movimentacaoErro('A data da movimentação não pode ser no futuro.', $respostaJson);
    }
    $stmtCriacao = $pdo->prepare('SELECT DATE(data_criacao) FROM usuarios WHERE id = ?');
    $stmtCriacao->execute([$usuario_id]);
    $criacaoConta = (string) $stmtCriacao->fetchColumn();
    if ($criacaoConta !== '' && $dataInformada < $criacaoConta) {
        movimentacaoErro('A data não pode ser anterior à criação da sua conta.', $respostaJson);
    }
    // Mesmo dia de hoje: mantém o horário atual; dias anteriores ficam ao meio-dia.
    $dataMovimentacao = $dia->format('Y-m-d') === $agora->format('Y-m-d') ? $agora : $dia->setTime(12, 0);
}

$sql = "
INSERT INTO movimentacoes
(
    usuario_id,
    tipo,
    categoria,
    descricao,
    valor,
    data_criacao
)
VALUES
(
    ?,
    ?,
    ?,
    ?,
    ?,
    ?
)
";

try {
    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $usuario_id,
        $tipo,
        $categoria,
        $descricao,
        $valor,
        $dataMovimentacao->format('Y-m-d H:i:s')
    ]);

    if ($respostaJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['sucesso' => true, 'id' => (int) $pdo->lastInsertId(), 'data' => $dataMovimentacao->format('Y-m-d')], JSON_UNESCAPED_UNICODE);
        exit;
    }
    // ?mov=ok avisa a carteira para notificar o calendário aberto em outras abas.
    header("Location: ../front-end/carteira.php?mov=ok");
    exit();
} catch (PDOException $e) {
    tratar_erro_bd($e, 'processa_movimentacao');
    movimentacaoErro('Não foi possível salvar a movimentação agora.', $respostaJson);
}

