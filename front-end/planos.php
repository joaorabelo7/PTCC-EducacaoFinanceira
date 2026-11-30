<?php
require_once __DIR__ . '/../asaas-pagamento/seguranca.php';
require_once __DIR__ . '/../asaas-pagamento/asaas.php';

$csrfToken = csrf_token();
$logado = !empty($_SESSION['id']);
$tema = 'escuro';
$planoUsuario = ['plano' => 'gratuito', 'expira_em' => null];

if ($logado) {
  try {
    $stmtTema = afdeDb()->prepare('SELECT tema FROM usuarios WHERE id = ? LIMIT 1');
    $stmtTema->execute([(int) $_SESSION['id']]);
    $temaUsuario = $stmtTema->fetchColumn();
    if (in_array($temaUsuario, ['claro', 'escuro'], true)) {
      $tema = $temaUsuario;
    }
    $planoUsuario = afdePlanoUsuario(afdeDb(), (int) $_SESSION['id']);
  } catch (Throwable $e) {
    // A página de planos continua acessível mesmo se o banco falhar.
    error_log('[planos] ' . $e->getMessage());
  }
}

/* Os valores cobrados vêm de afdePlanos() (asaas.php): a página só exibe. */
$precos = afdePlanos();
$planos = [
  [
    'id' => 'gratuito', 'ativo' => 'gratuito', 'nome' => 'Gratuito', 'classe' => '',
    'desc' => 'Para quem está começando a organizar a vida financeira.',
    'mensal' => 0.0, 'anual' => 0.0,
    'btn' => 'Começar grátis',
    'recursos' => [
      ['Carteira de investimentos (até 5 ativos)', true],
      ['Calculadora financeira', true],
      ['Controle de receitas e despesas', true],
      ['Trilhas de educação e comunidade', true],
      ['Analisador de ativos completo', false],
      ['Relatórios avançados e exportação', false],
      ['Suporte prioritário', false],
    ],
  ],
  [
    'id' => 'premium', 'ativo' => 'premium', 'nome' => 'Premium', 'classe' => 'popular', 'tag' => 'Mais popular',
    'desc' => 'Ferramentas completas para investir com mais segurança.',
    'mensal' => (float) $precos['premium']['mensal']['valor'],
    'anual' => round((float) $precos['premium']['anual']['valor'] / 12, 2),
    'btn' => 'Assinar Premium',
    'recursos' => [
      ['Tudo do plano Gratuito', true],
      ['Carteira ilimitada de ativos', true],
      ['Analisador de ativos completo', true],
      ['Relatórios avançados e exportação', true],
      ['Suporte prioritário', false],
    ],
  ],
  [
    'id' => 'pro', 'ativo' => 'premium_pro', 'nome' => 'Premium Pro', 'classe' => 'pro',
    'desc' => 'Para investidores que querem o máximo de análise e controle.',
    'mensal' => (float) $precos['pro']['mensal']['valor'],
    'anual' => round((float) $precos['pro']['anual']['valor'] / 12, 2),
    'btn' => 'Assinar Premium Pro',
    'recursos' => [
      ['Tudo do plano Premium', true],
      ['Múltiplas carteiras', true],
      ['Alertas personalizados de preço', true],
      ['Simulações e projeções avançadas', true],
      ['Acesso antecipado a novidades', true],
      ['Suporte prioritário', true],
    ],
  ],
];

$nomesPlano = ['gratuito' => 'Gratuito', 'premium' => 'Premium', 'premium_pro' => 'Premium Pro'];
$planoAtivo = $planoUsuario['plano'];
$expiraTexto = $planoUsuario['expira_em'] ? date('d/m/Y', strtotime((string) $planoUsuario['expira_em'])) : null;

function preco_partes(float $v): array {
  return explode(',', number_format($v, 2, ',', '.'));
}
?>
<!DOCTYPE html>
<html lang="pt-BR" class="<?= htmlspecialchars($tema, ENT_QUOTES, 'UTF-8') ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Compare os planos da AFDE e escolha o ciclo mensal ou anual com pagamento via Pix.">
  <title>Planos | AFDE</title>
  <link rel="icon" type="image/png" href="../img/favicon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/style.css?v=104">
  <link rel="stylesheet" href="../css/liquid-glass.css?v=111">
  <link rel="stylesheet" href="../css/style-plano.css?v=2">
</head>
<body class="planos-page">

<?php include_once 'navbar.php'; ?>

  <main class="planos-main">

    <section class="hero-planos">
      <span class="badge">Planos e preços</span>
      <h1>Escolha o plano ideal para <span class="destaque">o seu momento</span></h1>
      <p>Comece de graça e evolua quando quiser. Pagamentos avulsos via Pix, sem renovação automática.</p>

      <?php if ($logado): ?>
        <div class="plano-status <?= $planoAtivo !== 'gratuito' ? 'pago' : '' ?>" id="planoStatus">
          <?php if ($planoAtivo === 'gratuito'): ?>
            Você está no plano <strong>Gratuito</strong>.
          <?php else: ?>
            Seu plano: <strong><?= htmlspecialchars($nomesPlano[$planoAtivo] ?? 'Premium') ?></strong>
            · válido até <strong><?= htmlspecialchars((string) $expiraTexto) ?></strong>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="ciclo" role="group" aria-label="Ciclo de cobrança">
        <button type="button" class="ativo" data-ciclo="mensal" aria-pressed="true">Mensal</button>
        <button type="button" data-ciclo="anual" aria-pressed="false">Anual <small>-20%</small></button>
      </div>
    </section>

    <div class="content">

      <section class="planos-grid">
        <?php foreach ($planos as $p):
          [$im, $cm] = preco_partes($p['mensal']);
          [$ia, $ca] = preco_partes($p['anual']);
          $gratis = $p['mensal'] == 0;
          $atual = $logado && $planoAtivo === $p['ativo'];
        ?>
        <article class="plano-card glass-card <?= htmlspecialchars($p['classe']) ?> <?= $atual ? 'atual' : '' ?>" data-liquid-glass>
          <?php if ($atual): ?>
            <span class="plano-tag plano-tag-atual">Seu plano</span>
          <?php elseif (!empty($p['tag'])): ?>
            <span class="plano-tag"><?= htmlspecialchars($p['tag']) ?></span>
          <?php endif; ?>
          <h2><?= htmlspecialchars($p['nome']) ?></h2>
          <p class="plano-desc"><?= htmlspecialchars($p['desc']) ?></p>

          <div class="plano-preco">
            <span class="moeda">R$</span>
            <span class="valor" data-mensal="<?= $im ?>" data-anual="<?= $ia ?>"><?= $im ?></span>
            <span class="centavos" data-mensal=",<?= $cm ?>" data-anual=",<?= $ca ?>">,<?= $cm ?></span>
          </div>
          <p class="plano-periodo"
             data-mensal="<?= $gratis ? 'Grátis para sempre' : 'por mês' ?>"
             data-anual="<?= $gratis ? 'Grátis para sempre' : 'por mês, cobrado anualmente' ?>">
             <?= $gratis ? 'Grátis para sempre' : 'por mês' ?></p>

          <?php if ($gratis): ?>
            <?php if ($logado): ?>
              <span class="btn-plano desativado"><?= $atual ? 'Plano atual' : 'Incluído na sua conta' ?></span>
            <?php else: ?>
              <a href="cadastro.php" class="btn-plano"><?= htmlspecialchars($p['btn']) ?></a>
            <?php endif; ?>
          <?php elseif (!$logado): ?>
            <a href="login.php" class="btn-plano primario">Entre para assinar</a>
          <?php else: ?>
            <button type="button" class="btn-plano primario btn-assinar"
                    data-plano="<?= htmlspecialchars($p['id']) ?>"
                    data-nome="<?= htmlspecialchars($p['nome']) ?>"
                    data-mensal="<?= $p['mensal'] ?>" data-anual="<?= $p['anual'] ?>">
              <?= $atual ? 'Renovar ' . htmlspecialchars($p['nome']) : htmlspecialchars($p['btn']) ?>
            </button>
          <?php endif; ?>

          <ul class="plano-lista">
            <?php foreach ($p['recursos'] as [$texto, $ativo]): ?>
              <li class="<?= $ativo ? '' : 'off' ?>"><?= htmlspecialchars($texto) ?></li>
            <?php endforeach; ?>
          </ul>
        </article>
        <?php endforeach; ?>
      </section>

      <p class="garantia">Pagamento seguro via Pix · Sem renovação automática · Sem fidelidade</p>

      <section class="secao glass-card">
        <h2>Perguntas frequentes</h2>
        <div class="faq">
          <details>
            <summary>Como funciona o pagamento?</summary>
            <p>Ao escolher um plano, geramos uma cobrança Pix pelo Asaas. Você paga pelo QR Code ou pelo código copia e cola, e o plano é ativado assim que o pagamento é confirmado.</p>
          </details>
          <details>
            <summary>Posso trocar de plano depois?</summary>
            <p>Sim. Você pode assinar outro plano ou ciclo quando quiser. O novo período é somado ao tempo que você ainda tem, sem cálculo proporcional.</p>
          </details>
          <details>
            <summary>Existe fidelidade ou multa de cancelamento?</summary>
            <p>Não. As cobranças são avulsas e não renovam automaticamente. O acesso continua até o fim do período pago.</p>
          </details>
          <details>
            <summary>O que acontece com meus dados se eu voltar ao plano Gratuito?</summary>
            <p>Seus dados são mantidos. Apenas os recursos exclusivos dos planos pagos ficam indisponíveis.</p>
          </details>
        </div>
      </section>

    </div>
  </main>

  <?php if ($logado): ?>
  <div class="modal-overlay" id="modalCompra" hidden>
    <div class="modal-compra glass-card" role="dialog" aria-modal="true" aria-labelledby="mcTitulo">
      <button type="button" class="mc-fechar" aria-label="Fechar">&times;</button>
      <form action="../asaas-pagamento/cobranca-asaas.php" method="post" id="formCompra" autocomplete="off">
        <input type="hidden" name="plano" id="mcPlano">
        <input type="hidden" name="ciclo" id="mcCiclo" value="mensal">
        <span class="badge">Pagamento via Pix</span>
        <h2 id="mcTitulo">Assinar <span id="mcNome">Premium</span></h2>
        <div class="mc-resumo">
          <div class="ciclo mc-ciclo" role="group" aria-label="Ciclo de cobrança">
            <button type="button" class="ativo" data-ciclo="mensal">Mensal</button>
            <button type="button" data-ciclo="anual">Anual <small>-20%</small></button>
          </div>
          <div class="mc-total">
            <span id="mcPeriodo">Total por mês</span>
            <strong id="mcValor">R$ 0,00</strong>
          </div>
        </div>
        <div class="input-group"><label for="mcCpf">CPF ou CNPJ do pagador</label><input id="mcCpf" name="cpfCnpj" inputmode="numeric" autocomplete="off" maxlength="14" placeholder="Somente números" required></div>
        <div class="mc-pix"><p>O QR Code Pix será gerado ao confirmar. O pagamento fica associado à sua conta.</p></div>
        <p id="mcErro" class="mc-erro" role="alert" hidden></p>
        <button type="submit" class="btn-plano primario mc-confirmar">Gerar cobrança Pix</button>
        <p class="mc-nota">A cobrança vence em 3 dias.</p>
      </form>

      <section id="resultadoPix" class="mc-resultado" hidden aria-live="polite">
        <h3>Finalize o pagamento</h3>
        <p>Pedido <span id="pixPedido"></span> · <strong id="pixValor"></strong></p>
        <img id="pixImagem" class="mc-qr" alt="QR Code Pix para pagamento" hidden>
        <label for="pixCopiaECola">Pix copia e cola</label>
        <textarea id="pixCopiaECola" readonly rows="4"></textarea>
        <button type="button" id="copiarPix" class="btn-plano">Copiar código Pix</button>
        <p id="pixSemQr" hidden>O QR Code não ficou disponível. Você pode pagar pelo link do Asaas.</p>
        <a id="pixFatura" class="btn-plano primario" target="_blank" rel="noopener" hidden>Abrir pagamento no Asaas</a>
        <p id="pixAguardando" class="mc-aguardando"><span class="mc-spinner" aria-hidden="true"></span> Aguardando a confirmação do pagamento…</p>
      </section>

      <section id="resultadoPago" class="mc-resultado mc-sucesso" hidden aria-live="polite">
        <div class="mc-sucesso-icone" aria-hidden="true">✓</div>
        <h3>Pagamento confirmado!</h3>
        <p id="pagoTexto">Seu plano já está ativo.</p>
        <button type="button" class="btn-plano primario" onclick="location.reload()">Continuar</button>
      </section>
    </div>
  </div>

  <script>
    var ciclo = 'mensal', planoAtual = null, pedidoAtual = null, pollTimer = null, precisaQr = false, buscandoQr = false, tentativasQr = 0;
    var nomesPlano = { gratuito: 'Gratuito', premium: 'Premium', premium_pro: 'Premium Pro' };
    var brl = function (v) { return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); };
    function setCiclo(c) {
      ciclo = c;
      document.querySelectorAll('.ciclo button').forEach(function (b) {
        var ativo = b.dataset.ciclo === c;
        b.classList.toggle('ativo', ativo);
        b.setAttribute('aria-pressed', ativo);
      });
      document.querySelectorAll('.plano-card [data-mensal]:not(.btn-assinar)').forEach(function (el) { el.textContent = el.dataset[c]; });
      document.getElementById('mcCiclo').value = c;
      if (planoAtual) {
        var valorMensal = parseFloat(planoAtual.dataset[c]);
        document.getElementById('mcValor').textContent = brl(c === 'anual' ? Math.round(valorMensal * 12 * 100) / 100 : valorMensal);
        document.getElementById('mcPeriodo').textContent = c === 'anual' ? 'Total por ano (12x ' + brl(valorMensal) + ')' : 'Total por mês';
      }
    }
    document.querySelectorAll('.ciclo button').forEach(function (b) { b.addEventListener('click', function () { setCiclo(b.dataset.ciclo); }); });

    var modal = document.getElementById('modalCompra');
    var form = document.getElementById('formCompra');
    var ultimoFoco = null;
    function pararPolling() { if (pollTimer) { clearInterval(pollTimer); pollTimer = null; } }
    function abrirModal(btn) {
      planoAtual = btn; ultimoFoco = btn; pedidoAtual = null; pararPolling();
      document.getElementById('mcPlano').value = btn.dataset.plano;
      document.getElementById('mcNome').textContent = btn.dataset.nome;
      form.hidden = false;
      document.getElementById('resultadoPix').hidden = true;
      document.getElementById('resultadoPago').hidden = true;
      document.getElementById('mcErro').hidden = true;
      setCiclo(ciclo);
      modal.hidden = false;
      document.body.style.overflow = 'hidden';
      document.getElementById('mcCpf').focus();
    }
    function fecharModal() {
      modal.hidden = true;
      document.body.style.overflow = '';
      pararPolling();
      if (ultimoFoco) ultimoFoco.focus();
    }
    document.querySelectorAll('.btn-assinar').forEach(function (b) { b.addEventListener('click', function () { abrirModal(b); }); });
    modal.addEventListener('click', function (e) { if (e.target === modal) fecharModal(); });
    modal.querySelector('.mc-fechar').addEventListener('click', fecharModal);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) fecharModal(); });

    /* Verifica o pagamento a cada 5 s enquanto o Pix estiver na tela. */
    function verificarPagamento() {
      if (!pedidoAtual || buscandoQr) return;
      var pedirQr = precisaQr && tentativasQr < 3;
      if (pedirQr) { buscandoQr = true; tentativasQr++; }
      fetch('../asaas-pagamento/status-pedido.php?pedido=' + encodeURIComponent(pedidoAtual) + (pedirQr ? '&qr=1' : ''), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (pedirQr) buscandoQr = false;
          if (!d || !d.ok) return;
          if (d.qr && d.qr.pixCopiaECola) { precisaQr = false; mostrarQr(d.qr.pixCopiaECola, d.qr.pixImagem); }
          else if (pedirQr && tentativasQr >= 3) { precisaQr = false; document.getElementById('pixSemQr').textContent = 'O QR Code não ficou disponível agora. Clique em “Abrir pagamento no Asaas” para pagar com Pix por lá — o plano é ativado aqui automaticamente.'; }
          if (d.status === 'pago') {
            pararPolling();
            var validade = d.expiraEm ? ' até ' + new Date(String(d.expiraEm).replace(' ', 'T')).toLocaleDateString('pt-BR') : '';
            document.getElementById('pagoTexto').textContent = 'Plano ' + (nomesPlano[d.plano] || 'Premium') + ' ativo' + validade + '.';
            document.getElementById('resultadoPix').hidden = true;
            document.getElementById('resultadoPago').hidden = false;
          } else if (d.status === 'vencido' || d.status === 'cancelado' || d.status === 'erro') {
            pararPolling();
            document.getElementById('pixAguardando').textContent = 'Esta cobrança não está mais válida. Feche e gere uma nova.';
          }
        })
        .catch(function () { if (pedirQr) buscandoQr = false; /* tenta de novo no próximo ciclo */ });
    }

    function mostrarQr(codigo, imagem) {
      var campo = document.getElementById('pixCopiaECola');
      campo.value = codigo || '';
      campo.hidden = !codigo;
      campo.previousElementSibling.hidden = !codigo;
      document.getElementById('copiarPix').hidden = !codigo;
      var semQr = document.getElementById('pixSemQr');
      semQr.hidden = !!codigo;
      semQr.textContent = 'Gerando o QR Code Pix… isso pode levar alguns segundos. Se preferir, pague pelo link do Asaas.';
      var img = document.getElementById('pixImagem');
      img.hidden = !imagem;
      if (imagem) img.src = imagem;
    }

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var botao = form.querySelector('[type="submit"]');
      var erro = document.getElementById('mcErro');
      var cpf = document.getElementById('mcCpf').value.replace(/\D/g, '');
      erro.hidden = true;
      if (cpf.length !== 11 && cpf.length !== 14) {
        erro.textContent = 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).';
        erro.hidden = false;
        return;
      }
      botao.disabled = true;
      botao.textContent = 'Gerando cobrança…';
      try {
        var resposta = await fetch(form.action, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': <?= json_encode($csrfToken) ?> },
          body: JSON.stringify({ plano: document.getElementById('mcPlano').value, ciclo: document.getElementById('mcCiclo').value, cpfCnpj: cpf })
        });
        var texto = await resposta.text();
        var dados;
        try { dados = JSON.parse(texto); }
        catch (parseError) { throw new Error('O servidor retornou uma resposta inesperada (HTTP ' + resposta.status + ').'); }
        if (!resposta.ok || !dados.ok) {
          erro.textContent = dados.erro || dados.message || 'Não foi possível gerar a cobrança.';
          if (resposta.status === 401 || resposta.status === 403) erro.textContent += ' Recarregue a página e entre novamente.';
          erro.hidden = false;
          return;
        }
        pedidoAtual = dados.pedidoId;
        document.getElementById('pixPedido').textContent = '#' + dados.pedidoId;
        document.getElementById('pixValor').textContent = brl(Number(dados.valor));
        mostrarQr(dados.pixCopiaECola, dados.pixImagem);
        precisaQr = !dados.pixCopiaECola;
        buscandoQr = false;
        tentativasQr = 0;
        var fatura = document.getElementById('pixFatura');
        fatura.hidden = !dados.invoiceUrl;
        if (dados.invoiceUrl) fatura.href = dados.invoiceUrl;
        document.getElementById('pixAguardando').innerHTML = '<span class="mc-spinner" aria-hidden="true"></span> Aguardando a confirmação do pagamento…';
        form.hidden = true;
        document.getElementById('resultadoPix').hidden = false;
        pararPolling();
        pollTimer = setInterval(verificarPagamento, 5000);
        if (precisaQr) verificarPagamento();
      } catch (err) {
        erro.textContent = err.message || 'Falha de comunicação. Verifique sua conexão e tente novamente.';
        erro.hidden = false;
      } finally {
        botao.disabled = false;
        botao.textContent = 'Gerar cobrança Pix';
      }
    });
    document.getElementById('mcCpf').addEventListener('input', function () {
      this.value = this.value.replace(/\D/g, '').slice(0, 14);
    });
    document.getElementById('copiarPix').addEventListener('click', async function () {
      var campo = document.getElementById('pixCopiaECola');
      try { await navigator.clipboard.writeText(campo.value); }
      catch (e) { campo.select(); document.execCommand('copy'); }
      this.textContent = 'Código copiado';
    });
  </script>
  <?php else: ?>
  <script>
    document.querySelectorAll('.ciclo button').forEach(function (b) {
      b.addEventListener('click', function () {
        var c = b.dataset.ciclo;
        document.querySelectorAll('.ciclo button').forEach(function (x) { var on = x.dataset.ciclo === c; x.classList.toggle('ativo', on); x.setAttribute('aria-pressed', on); });
        document.querySelectorAll('.plano-card [data-mensal]').forEach(function (el) { el.textContent = el.dataset[c]; });
      });
    });
  </script>
  <?php endif; ?>

<script src="../JS/liquid-glass.js?v=111" defer></script>
<?php include '../suporte-ia/chatbot-widget.php'; ?>
<script src="../JS/acessibilidade.js" defer></script>
</body>
</html>
