<?php

require_once __DIR__ . '/../back-end/seguranca.php';
iniciar_sessao_segura();

require_once '../back-end/conexao.php';


if (!isset($_SESSION['id'])) {

    header('Location: login.php');

    exit;

}


$stmt = $pdo->prepare("
    SELECT
        id,
        nome,
        tema,
        data_criacao
    FROM usuarios
    WHERE id = ?
");


$stmt->execute([
    $_SESSION['id']
]);


$usuario = $stmt->fetch(
    PDO::FETCH_ASSOC
);


if (!$usuario) {

    session_destroy();

    header('Location: login.php');

    exit;

}


$tema = $usuario['tema'] ?? 'escuro';
if (!in_array($tema, ['claro', 'escuro'], true)) {
    $tema = 'escuro';
}
?>

<!DOCTYPE html>

<html
    lang="pt-BR"
    class="<?= htmlspecialchars($tema) ?>"
>

<head>
<meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Calendário Financeiro | AFDE
    </title>

    <link rel="icon" type="image/png" href="../img/favicon.png">

    <link
        rel="stylesheet"
        href="../css/calendario.css?v=6"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&display=swap"
        rel="stylesheet"
    >

    <link
        href="https://fonts.googleapis.com/icon?family=Material+Icons"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="../css/liquid-glass.css?v=111">

</head>


<body>
<?php include_once 'navbar.php'; ?>


<div class="background_shapes">

    <div class="shape shape1"></div>

    <div class="shape shape2"></div>

    <div class="shape shape3"></div>

</div>



<a
    href="carteira.php"
    class="btn_voltar"
>

    <span class="material-icons">
        arrow_back
    </span>

    Voltar para carteira

</a>



<main class="calendario_container">


    <!-- CABEÇALHO -->

    <section class="calendario_header glass">


        <div>


            <span class="calendario_eyebrow">

                Finanças

            </span>


            <h1>

                Calendário financeiro

            </h1>


            <p>

                Visualize lançamentos manuais e transações da sua conta conectada,
                acompanhe as categorias e veja sua evolução desde a criação da conta.

            </p>


        </div>


        <div class="calendar_icon">

            <span class="material-icons">

                calendar_month

            </span>

        </div>


    </section>



    <!-- NAVEGAÇÃO DOS MESES -->

    <section class="month_navigation glass">


        <button
            id="btnAnterior"
            class="month_button"
        >

            <span class="material-icons">

                chevron_left

            </span>

        </button>


        <div class="month_title_container">


            <span>

                Período selecionado

            </span>


            <h2 id="mesTitulo">

                Carregando...

            </h2>

            <small id="fonteDados" class="data_source">
                Carregando lançamentos...
            </small>


        </div>


        <button
            id="btnProximo"
            class="month_button"
        >

            <span class="material-icons">

                chevron_right

            </span>

        </button>


    </section>



    <!-- STATUS DO BANCO + AÇÕES -->
    <section class="sync_bar glass" aria-live="polite">
        <div class="sync_info">
            <span class="material-icons" id="bancoIcone">account_balance</span>
            <div>
                <strong id="bancoStatus">Verificando conta conectada…</strong>
                <small id="atualizadoEm">Os dados se atualizam sozinhos ao lançar movimentações ou sincronizar o banco.</small>
            </div>
        </div>
        <div class="sync_actions">
            <button type="button" class="sync_button" id="btnSincronizar">
                <span class="material-icons">sync</span>
                <span>Sincronizar banco</span>
            </button>
            <a class="sync_button sync_link hidden" id="btnConectarBanco" href="carteira.php#openFinance">
                <span class="material-icons">link</span>
                <span>Conectar banco</span>
            </a>
            <button type="button" class="sync_button primary" id="btnNovaMovimentacao">
                <span class="material-icons">add</span>
                <span>Nova movimentação</span>
            </button>
        </div>
    </section>

    <!-- GRADE DO MÊS -->
    <section class="calendar_card glass" aria-labelledby="calendarioTitulo">
        <div class="calendar_card_header">
            <div>
                <h2 id="calendarioTitulo">Dias do mês</h2>
                <p>Clique em um dia para ver as movimentações ou lançar uma nova.</p>
            </div>
            <div class="calendar_legend" aria-hidden="true">
                <span><i class="dot entrada"></i>Entradas</span>
                <span><i class="dot saida"></i>Saídas</span>
            </div>
        </div>
        <div class="calendar_weekdays" aria-hidden="true">
            <span>Dom</span><span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span>
        </div>
        <div id="calendarGrid" class="calendar_grid" role="grid" aria-label="Dias do mês selecionado"></div>
    </section>

    <!-- DETALHE DO DIA -->
    <section id="diaDetalhe" class="day_detail glass" aria-live="polite">
        <div class="day_detail_header">
            <div>
                <span class="calendario_eyebrow" id="diaRotulo">Dia selecionado</span>
                <h2 id="diaTitulo">Selecione um dia</h2>
            </div>
            <div class="day_totals">
                <span class="positive" id="diaReceitas">+ R$ 0,00</span>
                <span class="negative" id="diaDespesas">- R$ 0,00</span>
            </div>
        </div>
        <ul id="diaLista" class="day_list"></ul>
        <button type="button" class="sync_button primary hidden" id="btnLancarNoDia">
            <span class="material-icons">add</span>
            <span>Lançar movimentação neste dia</span>
        </button>
    </section>

    <!-- CONTEÚDO -->

    <section
        id="dashboard"
        class="dashboard_grid"
    >


        <!-- GRÁFICO -->

        <div class="chart_card glass">


            <div class="chart_header">


                <div>


                    <h2>

                        Despesas por categoria

                    </h2>


                    <p>

                        Distribuição das suas despesas.

                    </p>


                </div>


                <div class="chart_badge">

                    <span class="material-icons">

                        pie_chart

                    </span>

                </div>


            </div>



            <div
                id="chartArea"
                class="chart_area"
            >


                <canvas
                    id="graficoPizza"
                ></canvas>


                <div
                    id="emptyChart"
                    class="empty_chart hidden"
                >


                    <span class="material-icons">

                        pie_chart_outline

                    </span>


                    <h3>

                        Nenhuma despesa

                    </h3>


                    <p>

                        Não existem movimentações
                        neste período.

                    </p>


                </div>


            </div>


        </div>



        <!-- RESUMO -->

        <div class="summary_column">


            <div class="summary_card glass-card">


                <div class="summary_top">


                    <div class="summary_icon receita">

                        <span class="material-icons">

                            trending_up

                        </span>

                    </div>


                    <span>

                        Receitas

                    </span>


                </div>


                <strong
                    id="receitas"
                    class="positive"
                >

                    R$ 0,00

                </strong>


            </div>



            <div class="summary_card glass-card">


                <div class="summary_top">


                    <div class="summary_icon despesa">

                        <span class="material-icons">

                            trending_down

                        </span>

                    </div>


                    <span>

                        Despesas

                    </span>


                </div>


                <strong
                    id="despesas"
                    class="negative"
                >

                    R$ 0,00

                </strong>


            </div>



            <div class="summary_card glass-card">


                <div class="summary_top">


                    <div class="summary_icon resultado">

                        <span class="material-icons">

                            analytics

                        </span>

                    </div>


                    <span>

                        Resultado

                    </span>


                </div>


                <strong
                    id="resultado"
                >

                    R$ 0,00

                </strong>


            </div>


        </div>


    </section>



    <!-- HISTÓRICO DESDE A CRIAÇÃO DA CONTA -->

    <section class="history_card glass">

        <div class="history_header">

            <div>

                <h2>Histórico mensal</h2>

                <p id="historicoDescricao">
                    Receitas e despesas de todos os meses desde a criação da sua conta.
                </p>

            </div>

            <div class="chart_badge">
                <span class="material-icons">timeline</span>
            </div>

        </div>

        <div class="history_chart_area">
            <canvas id="graficoHistorico"></canvas>
            <div id="emptyHistorico" class="empty_chart hidden">
                <span class="material-icons">timeline</span>
                <h3>Histórico vazio</h3>
                <p>As transações aparecerão aqui depois da sincronização.</p>
            </div>
        </div>

    </section>


    <!-- LEGENDA -->

    <section
        id="legenda"
        class="legend_card glass"
    >


        <div class="legend_header">


            <h2>

                Categorias

            </h2>


            <span
                id="quantidadeMovimentacoes"
            >

                0 movimentações

            </span>


        </div>


        <div
            id="listaCategorias"
            class="category_list"
        >

        </div>


    </section>


</main>



<!-- MODAL: NOVA MOVIMENTAÇÃO -->
<div id="modalMov" class="mov_modal" role="dialog" aria-modal="true" aria-labelledby="modalMovTitulo" hidden>
    <form id="formMov" class="mov_modal_box glass" novalidate>
        <input type="hidden" id="movId" name="id" value="">
        <div class="mov_modal_header">
            <h2 id="modalMovTitulo">Nova movimentação</h2>
            <button type="button" class="mov_close" id="fecharModalMov" aria-label="Fechar">
                <span class="material-icons">close</span>
            </button>
        </div>
        <label for="movData">Data</label>
        <input id="movData" name="data" type="date" required>
        <label for="movTipo">Tipo</label>
        <select id="movTipo" name="tipo" required>
            <option value="" selected disabled>Selecione</option>
            <option value="entrada">Entrada</option>
            <option value="saida">Saída</option>
        </select>
        <label for="movCategoria">Categoria</label>
        <select id="movCategoria" name="categoria" required disabled>
            <option value="" selected disabled>Selecione o tipo primeiro</option>
        </select>
        <label for="movValor">Valor</label>
        <input id="movValor" name="valor" type="number" step="0.01" min="0.01" inputmode="decimal" required>
        <label for="movDescricao">Descrição</label>
        <input id="movDescricao" name="descricao" type="text" maxlength="255" placeholder="Ex.: Compra do mês" required>
        <p id="movErro" class="mov_error" role="alert"></p>
        <button type="submit" class="sync_button primary mov_submit">
            <span class="material-icons">check</span>
            <span id="movSubmitTexto">Salvar movimentação</span>
        </button>
        <button type="button" class="sync_button mov_delete hidden" id="btnExcluirMov">
            <span class="material-icons">delete</span>
            <span>Excluir movimentação</span>
        </button>
    </form>
</div>

<!-- CHART.JS -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>


<script>


/* ==========================================
   ELEMENTOS
========================================== */

const mesTitulo =
    document.getElementById(
        'mesTitulo'
    );


const btnAnterior =
    document.getElementById(
        'btnAnterior'
    );


const btnProximo =
    document.getElementById(
        'btnProximo'
    );


const receitasEl =
    document.getElementById(
        'receitas'
    );


const despesasEl =
    document.getElementById(
        'despesas'
    );


const resultadoEl =
    document.getElementById(
        'resultado'
    );


const listaCategorias =
    document.getElementById(
        'listaCategorias'
    );


const emptyChart =
    document.getElementById(
        'emptyChart'
    );


const quantidadeMovimentacoes =
    document.getElementById(
        'quantidadeMovimentacoes'
    );


const fonteDados =
    document.getElementById(
        'fonteDados'
    );


const historicoDescricao =
    document.getElementById(
        'historicoDescricao'
    );


const emptyHistorico =
    document.getElementById(
        'emptyHistorico'
    );


const canvasHistorico =
    document.getElementById(
        'graficoHistorico'
    );


/* ==========================================
   DATA ATUAL
========================================== */

const hoje = new Date();


let mesAtual =
    hoje.getMonth() + 1;


let anoAtual =
    hoje.getFullYear();


let grafico = null;
let graficoHistorico = null;
let sincronizacaoInicial = null;


const nomesMeses = [

    'Janeiro',
    'Fevereiro',
    'Março',
    'Abril',
    'Maio',
    'Junho',
    'Julho',
    'Agosto',
    'Setembro',
    'Outubro',
    'Novembro',
    'Dezembro'

];



/* ==========================================
   FORMATAR MOEDA
========================================== */

/* Escapa texto vindo do banco antes de inserir no HTML. */
function escaparCategoria(valor) {
    return String(valor ?? '').replace(/[&<>'"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' })[c]);
}

function formatarMoeda(valor) {

    return new Intl.NumberFormat(

        'pt-BR',

        {

            style: 'currency',

            currency: 'BRL'

        }

    ).format(valor);

}



/* ==========================================
   CORES DO GRÁFICO
========================================== */

const cores = [

    '#54e39a',

    '#4dabf7',

    '#9775fa',

    '#ff922b',

    '#f06595',

    '#20c997',

    '#ffd43b',

    '#748ffc'

];



async function sincronizarSeNecessario() {

    if (sincronizacaoInicial) {
        return sincronizacaoInicial;
    }

    sincronizacaoInicial = fetch(
        '../open-finance/sincronizar.php',
        {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
            }
        }
    )
        .then(async resposta => {
            const dados = await resposta.json();
            if (!resposta.ok || dados.success === false) {
                throw new Error(dados.error || 'Sincronização indisponível.');
            }
            return dados;
        })
        .catch(erro => {
            console.warn('Sincronização Open Finance:', erro.message);
            return null;
        });

    return sincronizacaoInicial;
}


/* ==========================================
   CARREGAR DADOS
========================================== */

async function carregarDados() {

    await sincronizarSeNecessario();

    const url =
        `../back-end/dados_grafico.php?mes=${mesAtual}&ano=${anoAtual}`;


    try {


        const resposta =
            await fetch(url);


        const dados =
            await resposta.json();


        if (!dados.sucesso) {

            return;

        }


        atualizarTela(
            dados
        );


    } catch (erro) {

        console.error(
            'Erro ao carregar gráfico:',
            erro
        );

    }

}



/* ==========================================
   CARREGAR HISTÓRICO MENSAL
========================================== */

async function carregarHistorico() {

    await sincronizarSeNecessario();

    try {

        const resposta = await fetch(
            '../back-end/dados_historico.php',
            { cache: 'no-store' }
        );

        const dados = await resposta.json();

        if (!resposta.ok || !dados.sucesso) {
            throw new Error(dados.mensagem || 'Não foi possível carregar o histórico.');
        }

        historicoDescricao.textContent = dados.periodo?.descricao ||
            'Receitas e despesas de todos os meses desde a criação da sua conta.';

        if (!dados.meses?.length) {
            emptyHistorico.classList.remove('hidden');
            canvasHistorico.style.display = 'none';
            return;
        }

        emptyHistorico.classList.add('hidden');
        canvasHistorico.style.display = 'block';

        if (graficoHistorico) {
            graficoHistorico.destroy();
        }

        const coresHistorico = [
            '#ff6b6b', '#ff922b', '#ffd43b', '#54e39a',
            '#4dabf7', '#9775fa', '#f06595', '#20c997'
        ];
        const categoriasHistorico = dados.categorias || [];
        const datasetsHistorico = categoriasHistorico.map((categoria, index) => ({
            type: 'bar',
            label: categoria,
            data: dados.meses.map(item => item.categorias?.[categoria] || 0),
            backgroundColor: coresHistorico[index % coresHistorico.length],
            borderRadius: 6,
            maxBarThickness: 34,
            stack: 'despesas'
        }));
        datasetsHistorico.push({
            type: 'line',
            label: 'Receitas',
            data: dados.meses.map(item => item.receitas),
            borderColor: '#54e39a',
            backgroundColor: '#54e39a',
            pointBackgroundColor: '#54e39a',
            pointRadius: 4,
            borderWidth: 3,
            tension: .3,
            fill: false,
            order: 0
        });

        graficoHistorico = new Chart(canvasHistorico, {
            type: 'bar',
            data: {
                labels: dados.meses.map(item => item.rotulo),
                datasets: datasetsHistorico
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        stacked: true,
                        ticks: { color: 'rgba(255,255,255,.65)' },
                        grid: { display: false }
                    },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        ticks: {
                            color: 'rgba(255,255,255,.65)',
                            callback: value => formatarMoeda(value)
                        },
                        grid: { color: 'rgba(255,255,255,.08)' }
                    }
                },
                plugins: {
                    legend: {
                        labels: { color: 'rgba(255,255,255,.78)' }
                    },
                    tooltip: {
                        callbacks: {
                            label: context => ' ' + context.dataset.label + ': ' + formatarMoeda(context.raw)
                        }
                    }
                }
            }
        });

    } catch (erro) {
        console.error('Erro ao carregar histórico:', erro);
        historicoDescricao.textContent = erro.message;
        emptyHistorico.classList.remove('hidden');
        canvasHistorico.style.display = 'none';
    }

}


/* ==========================================
   ATUALIZAR TELA
========================================== */

function atualizarTela(dados) {


    mesTitulo.textContent =
        `${nomesMeses[mesAtual - 1]} ${anoAtual}`;


    /* RESUMO */

    receitasEl.textContent =
        formatarMoeda(
            dados.resumo.receitas
        );


    despesasEl.textContent =
        formatarMoeda(
            dados.resumo.despesas
        );


    resultadoEl.textContent =
        formatarMoeda(
            dados.resumo.resultado
        );


    resultadoEl.className =
        dados.resumo.resultado >= 0

            ? 'positive'

            : 'negative';


    quantidadeMovimentacoes.textContent =
        `${dados.quantidade} movimentação${dados.quantidade === 1 ? '' : 'ões'}`;

    const fontes = dados.fontes || {};
    fonteDados.textContent =
        `${fontes.open_finance || 0} da conta conectada · ${fontes.manual || 0} ${fontes.manual === 1 ? 'manual' : 'manuais'}`;


    /* GRÁFICO */

    if (
        dados.grafico.labels.length === 0
    ) {


        emptyChart.classList.remove(
            'hidden'
        );


        document
            .getElementById(
                'graficoPizza'
            )
            .style.display = 'none';


        if (grafico) {

            grafico.destroy();

            grafico = null;

        }


    } else {


        emptyChart.classList.add(
            'hidden'
        );


        const canvas =
            document.getElementById(
                'graficoPizza'
            );


        canvas.style.display =
            'block';


        if (grafico) {

            grafico.destroy();

        }


        grafico =
            new Chart(

                canvas,

                {

                    type: 'doughnut',


                    data: {

                        labels:
                            dados.grafico.labels,


                        datasets: [

                            {

                                data:
                                    dados.grafico.valores,


                                backgroundColor:

                                    dados
                                        .grafico
                                        .valores
                                        .map(
                                            (
                                                _,
                                                index
                                            ) =>
                                                cores[
                                                    index %
                                                    cores.length
                                                ]
                                        ),


                                borderWidth:
                                    0,

                                borderRadius:
                                    8

                            }

                        ]

                    },


                    options: {

                        responsive:
                            true,


                        maintainAspectRatio:
                            false,


                        cutout:
                            '65%',


                        animation: {

                            animateRotate:
                                true,

                            duration:
                                1000

                        },


                        plugins: {

                            legend: {

                                display:
                                    false

                            },


                            tooltip: {

                                callbacks: {

                                    label:

                                        function(
                                            context
                                        ) {

                                            return (
                                                ' ' +
                                                context.label +
                                                ': ' +
                                                formatarMoeda(
                                                    context.raw
                                                )
                                            );

                                        }

                                }

                            }

                        }

                    }

                }

            );


    }


    /* LEGENDA */

    listaCategorias.innerHTML = '';


    dados.grafico.labels.forEach(

        (
            categoria,
            index
        ) => {


            const item =
                document.createElement(
                    'div'
                );


            item.className =
                'category_item';


            const cor =
                cores[
                    index %
                    cores.length
                ];


            item.innerHTML = `

                <div class="category_left">

                    <span
                        class="category_color"
                        style="background:${cor}"
                    ></span>

                    <span>

                        ${escaparCategoria(categoria)}

                    </span>

                </div>


                <strong>

                    ${formatarMoeda(
                        dados.grafico.valores[index]
                    )}

                </strong>

            `;


            listaCategorias.appendChild(
                item
            );


        }

    );


}



/* ==========================================
   MÊS ANTERIOR
========================================== */

btnAnterior.addEventListener(

    'click',

    () => {


        mesAtual--;


        if (mesAtual < 1) {

            mesAtual = 12;

            anoAtual--;

        }


        carregarDados();

    }

);



/* ==========================================
   PRÓXIMO MÊS
========================================== */

btnProximo.addEventListener(

    'click',

    () => {

        // Meses futuros liberados: o usuário pode planejar lançamentos em qualquer data.
        if (anoAtual >= 2100 && mesAtual >= 12) return;

        mesAtual++;


        if (mesAtual > 12) {

            mesAtual = 1;

            anoAtual++;

        }


        carregarDados();

    }

);



/* ==========================================
   INICIAR
========================================== */

carregarDados();
carregarHistorico();


</script>
<script>
/* ==========================================
   CALENDÁRIO DINÂMICO
   Grade de dias, detalhe do dia, lançamento rápido
   e atualização automática (outras abas, banco e foco).
========================================== */
(() => {
    const CANAL = 'afde-financas';
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const estado = { dados: null, diaSelecionado: null, ultimaCarga: 0, carregando: null };

    const grid = document.getElementById('calendarGrid');
    const diaTitulo = document.getElementById('diaTitulo');
    const diaRotulo = document.getElementById('diaRotulo');
    const diaLista = document.getElementById('diaLista');
    const diaReceitas = document.getElementById('diaReceitas');
    const diaDespesas = document.getElementById('diaDespesas');
    const btnLancarNoDia = document.getElementById('btnLancarNoDia');
    const bancoStatus = document.getElementById('bancoStatus');
    const bancoIcone = document.getElementById('bancoIcone');
    const atualizadoEm = document.getElementById('atualizadoEm');
    const btnSincronizar = document.getElementById('btnSincronizar');
    const btnConectarBanco = document.getElementById('btnConectarBanco');
    const modal = document.getElementById('modalMov');
    const form = document.getElementById('formMov');
    const movData = document.getElementById('movData');
    const movTipo = document.getElementById('movTipo');
    const movCategoria = document.getElementById('movCategoria');
    const movErro = document.getElementById('movErro');
    const movId = document.getElementById('movId');
    const movValor = document.getElementById('movValor');
    const movDescricao = document.getElementById('movDescricao');
    const movTitulo = document.getElementById('modalMovTitulo');
    const movSubmitTexto = document.getElementById('movSubmitTexto');
    const btnExcluirMov = document.getElementById('btnExcluirMov');

    const categoriasMov = {
        entrada: ['Salário', 'Freelance', 'Investimentos', 'Presente', 'Outros'],
        saida: ['Alimentação', 'Transporte', 'Moradia', 'Contas', 'Saúde', 'Educação', 'Lazer', 'Outros']
    };
    const diasSemana = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];

    const esc = valor => String(valor ?? '').replace(/[&<>'"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' })[c]);
    const pad = n => String(n).padStart(2, '0');
    const isoDia = dia => `${anoAtual}-${pad(mesAtual)}-${pad(dia)}`;
    const compacto = valor => valor >= 1000
        ? 'R$ ' + new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 }).format(valor / 1000) + 'k'
        : 'R$ ' + new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 }).format(valor);

    /* ---------- Integração com o carregamento existente ---------- */
    const atualizarTelaOriginal = atualizarTela;
    atualizarTela = function (dados) {
        // Ao trocar de mês rápido, respostas antigas podem chegar depois: ignora as que não são do mês exibido.
        if (dados.periodo && (Number(dados.periodo.mes) !== mesAtual || Number(dados.periodo.ano) !== anoAtual)) return;
        atualizarTelaOriginal(dados);
        estado.dados = dados;
        estado.ultimaCarga = Date.now();
        const hojeIso = dados.hoje;
        const mesmoMesDeHoje = hojeIso && hojeIso.startsWith(`${anoAtual}-${pad(mesAtual)}`);
        if (!estado.diaSelecionado || estado.diaSelecionado.mes !== `${anoAtual}-${mesAtual}`) {
            estado.diaSelecionado = mesmoMesDeHoje ? { mes: `${anoAtual}-${mesAtual}`, dia: Number(hojeIso.slice(8, 10)) } : null;
        }
        renderGrade();
        renderDetalhe();
        renderBanco();
        atualizarNavegacao();
        atualizadoEm.textContent = 'Atualizado às ' + new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) + ' · atualiza sozinho ao lançar movimentações ou sincronizar o banco.';
    };

    function recarregar() {
        if (estado.carregando) return estado.carregando;
        estado.carregando = Promise.all([carregarDados(), carregarHistorico()])
            .finally(() => { estado.carregando = null; });
        return estado.carregando;
    }

    /* ---------- Grade de dias ---------- */
    function renderGrade() {
        const dados = estado.dados;
        if (!dados) return;
        const primeiroDiaSemana = new Date(anoAtual, mesAtual - 1, 1).getDay();
        const totalDias = new Date(anoAtual, mesAtual, 0).getDate();
        const dias = dados.dias || {};
        const fragmento = document.createDocumentFragment();

        for (let i = 0; i < primeiroDiaSemana; i++) {
            const vazio = document.createElement('span');
            vazio.className = 'calendar_day empty';
            vazio.setAttribute('aria-hidden', 'true');
            fragmento.appendChild(vazio);
        }

        for (let dia = 1; dia <= totalDias; dia++) {
            const iso = isoDia(dia);
            const info = dias[dia] || null;
            // Todos os dias são clicáveis; dias futuros só ganham um visual diferente.
            const futuro = iso > dados.hoje;
            const botao = document.createElement('button');
            botao.type = 'button';
            botao.className = 'calendar_day';
            if (iso === dados.hoje) botao.classList.add('today');
            if (futuro) botao.classList.add('future');
            if (estado.diaSelecionado && estado.diaSelecionado.dia === dia) botao.classList.add('selected');
            if (info) botao.classList.add('has_moves');
            const partes = [`${dia} de ${nomesMeses[mesAtual - 1]}`];
            if (info) partes.push(`${info.quantidade} movimentação${info.quantidade === 1 ? '' : 'ões'}`);
            botao.setAttribute('aria-label', partes.join(', '));
            botao.innerHTML = `<span class="day_number">${dia}</span>` + (info ? `
                <span class="day_values">
                    ${info.receitas > 0 ? `<span class="day_in">+${compacto(info.receitas)}</span>` : ''}
                    ${info.despesas > 0 ? `<span class="day_out">-${compacto(info.despesas)}</span>` : ''}
                </span>
                <span class="day_count">${info.quantidade}</span>` : '');
            botao.addEventListener('click', () => selecionarDia(dia));
            fragmento.appendChild(botao);
        }
        grid.replaceChildren(fragmento);
    }

    function selecionarDia(dia) {
        estado.diaSelecionado = { mes: `${anoAtual}-${mesAtual}`, dia };
        renderGrade();
        renderDetalhe();
        if (window.matchMedia('(max-width: 900px)').matches) {
            document.getElementById('diaDetalhe').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    /* ---------- Detalhe do dia ---------- */
    function renderDetalhe() {
        const dados = estado.dados;
        const selecionado = estado.diaSelecionado;
        if (!dados || !selecionado) {
            diaRotulo.textContent = nomesMeses[mesAtual - 1] + ' ' + anoAtual;
            diaTitulo.textContent = 'Selecione um dia';
            diaReceitas.textContent = '+ ' + formatarMoeda(0);
            diaDespesas.textContent = '- ' + formatarMoeda(0);
            diaLista.innerHTML = '<li class="day_empty">Clique em um dia da grade para ver as movimentações.</li>';
            btnLancarNoDia.classList.add('hidden');
            return;
        }
        const { dia } = selecionado;
        const data = new Date(anoAtual, mesAtual - 1, dia);
        diaRotulo.textContent = diasSemana[data.getDay()];
        diaTitulo.textContent = `${dia} de ${nomesMeses[mesAtual - 1]} de ${anoAtual}`;
        const itens = (dados.movimentacoes || []).filter(m => m.dia === dia);
        const info = (dados.dias || {})[dia] || { receitas: 0, despesas: 0 };
        diaReceitas.textContent = '+ ' + formatarMoeda(info.receitas);
        diaDespesas.textContent = '- ' + formatarMoeda(info.despesas);
        diaLista.innerHTML = itens.length ? itens.map(m => `
            <li class="day_item ${m.tipo}">
                <span class="material-icons day_item_icon">${m.tipo === 'entrada' ? 'south_west' : 'north_east'}</span>
                <div class="day_item_text">
                    <strong>${esc(m.descricao || m.categoria)}</strong>
                    <small>${esc(m.categoria)} · ${esc(m.hora)} · ${m.fonte === 'open_finance' ? 'Banco conectado' : 'Lançamento manual'}</small>
                </div>
                <span class="day_item_value">${m.tipo === 'entrada' ? '+' : '-'} ${formatarMoeda(m.valor)}</span>
                ${m.fonte === 'manual' ? `
                <span class="day_item_actions">
                    <button type="button" class="day_item_btn" data-editar-mov="${Number(m.id)}" aria-label="Editar movimentação" title="Editar">
                        <span class="material-icons">edit</span>
                    </button>
                    <button type="button" class="day_item_btn danger" data-excluir-mov="${Number(m.id)}" aria-label="Excluir movimentação" title="Excluir">
                        <span class="material-icons">delete</span>
                    </button>
                </span>` : `<span class="day_item_actions locked" title="Movimentações do banco conectado não podem ser editadas aqui"><span class="material-icons">lock</span></span>`}
            </li>`).join('') : '<li class="day_empty">Nenhuma movimentação neste dia.</li>';
        const iso = isoDia(dia);
        btnLancarNoDia.classList.remove('hidden');
        btnLancarNoDia.dataset.iso = iso;
    }

    /* ---------- Banco conectado ---------- */
    function renderBanco() {
        const banco = estado.dados?.banco || {};
        if (banco.conectado) {
            const quando = banco.sincronizado_em ? new Date(String(banco.sincronizado_em).replace(' ', 'T')) : null;
            bancoStatus.textContent = `${banco.contas} conta${banco.contas === 1 ? '' : 's'} conectada${banco.contas === 1 ? '' : 's'}` +
                (quando && !isNaN(quando) ? ' · sincronizado em ' + quando.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '');
            bancoIcone.textContent = 'account_balance';
            btnSincronizar.classList.remove('hidden');
            btnConectarBanco.classList.add('hidden');
        } else {
            bancoStatus.textContent = 'Nenhum banco conectado · mostrando só lançamentos manuais';
            bancoIcone.textContent = 'link_off';
            btnSincronizar.classList.add('hidden');
            btnConectarBanco.classList.remove('hidden');
        }
    }

    btnSincronizar.addEventListener('click', async () => {
        btnSincronizar.disabled = true;
        btnSincronizar.classList.add('loading');
        bancoStatus.textContent = 'Sincronizando com o banco…';
        try {
            const resposta = await fetch('../open-finance/sincronizar.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'X-CSRF-Token': csrf }
            });
            const dados = await resposta.json().catch(() => ({}));
            if (!resposta.ok || dados.success === false) throw new Error(dados.error || 'Não foi possível sincronizar agora.');
            await recarregar();
            avisarOutrasAbas('banco');
        } catch (erro) {
            bancoStatus.textContent = erro.message;
        } finally {
            btnSincronizar.disabled = false;
            btnSincronizar.classList.remove('loading');
        }
    });

    /* ---------- Navegação entre meses (respeita criação da conta e mês atual) ---------- */
    function atualizarNavegacao() {
        const dados = estado.dados;
        if (!dados) return;
        // Navegação livre entre meses (limitada só à faixa aceita pelo servidor: 2000–2100).
        btnAnterior.disabled = anoAtual <= 2000 && mesAtual <= 1;
        btnProximo.disabled = anoAtual >= 2100 && mesAtual >= 12;
    }
    btnAnterior.addEventListener('click', event => { if (btnAnterior.disabled) event.stopImmediatePropagation(); }, true);

    function irParaData(iso) {
        anoAtual = Number(iso.slice(0, 4));
        mesAtual = Number(iso.slice(5, 7));
        estado.diaSelecionado = { mes: `${anoAtual}-${mesAtual}`, dia: Number(iso.slice(8, 10)) };
    }

    /* ---------- Modal de nova movimentação ---------- */
    function preencherCategorias(extra) {
        const itens = [...(categoriasMov[movTipo.value] || [])];
        if (extra && movTipo.value && !itens.includes(extra)) itens.unshift(extra);
        movCategoria.disabled = !itens.length;
        movCategoria.innerHTML = itens.length
            ? '<option value="" selected disabled>Selecione</option>' + itens.map(c => `<option value="${esc(c)}">${esc(c)}</option>`).join('')
            : '<option value="" selected disabled>Selecione o tipo primeiro</option>';
    }
    movTipo.addEventListener('change', () => preencherCategorias());

    function abrirModal(iso, mov = null) {
        const dados = estado.dados;
        form.reset();
        movErro.textContent = '';
        movData.min = '2000-01-01';
        movData.max = '2100-12-31';
        movData.value = iso || dados?.hoje || '';
        movId.value = mov ? String(mov.id) : '';
        movTitulo.textContent = mov ? 'Editar movimentação' : 'Nova movimentação';
        movSubmitTexto.textContent = mov ? 'Salvar alterações' : 'Salvar movimentação';
        btnExcluirMov.classList.toggle('hidden', !mov);
        if (mov) {
            movTipo.value = mov.tipo;
            preencherCategorias(mov.categoria);
            movCategoria.value = mov.categoria;
            movValor.value = Number(mov.valor).toFixed(2);
            movDescricao.value = mov.descricao || '';
        } else {
            preencherCategorias();
        }
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        setTimeout(() => movTipo.focus(), 30);
    }
    function fecharModal() {
        modal.hidden = true;
        document.body.style.overflow = '';
    }
    document.getElementById('btnNovaMovimentacao').addEventListener('click', () => {
        const sel = estado.diaSelecionado;
        const iso = sel ? isoDia(sel.dia) : null;
        abrirModal(iso);
    });
    btnLancarNoDia.addEventListener('click', () => abrirModal(isoDia(estado.diaSelecionado.dia)));
    document.getElementById('fecharModalMov').addEventListener('click', fecharModal);
    modal.addEventListener('click', event => { if (event.target === modal) fecharModal(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && !modal.hidden) fecharModal(); });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        movErro.textContent = '';
        if (!form.reportValidity()) return;
        const botao = form.querySelector('button[type="submit"]');
        botao.disabled = true;
        try {
            const corpo = new FormData(form);
            corpo.append('csrf_token', csrf);
            const editando = movId.value !== '';
            if (editando) corpo.append('acao', 'editar'); else corpo.delete('id');
            const resposta = await fetch(editando ? '../back-end/editar_movimentacao.php' : '../back-end/processa_movimentacao.php', {
                method: 'POST', credentials: 'same-origin', body: corpo,
                headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf }
            });
            const dados = await resposta.json().catch(() => ({ sucesso: false, mensagem: 'Resposta inválida do servidor.' }));
            if (!resposta.ok || !dados.sucesso) throw new Error(dados.mensagem || 'Não foi possível salvar.');
            fecharModal();
            irParaData(dados.data);
            await recarregar();
            avisarOutrasAbas('movimentacao');
        } catch (erro) {
            movErro.textContent = erro.message;
        } finally {
            botao.disabled = false;
        }
    });

    /* ---------- Editar / excluir movimentações manuais ---------- */
    function buscarMov(id) {
        return (estado.dados?.movimentacoes || []).find(m => m.fonte === 'manual' && Number(m.id) === Number(id)) || null;
    }

    async function excluirMov(id) {
        const mov = buscarMov(id);
        const nome = mov ? (mov.descricao || mov.categoria) : 'esta movimentação';
        if (!confirm(`Excluir "${nome}"? Essa ação não pode ser desfeita.`)) return false;
        const corpo = new FormData();
        corpo.append('acao', 'excluir');
        corpo.append('id', String(id));
        corpo.append('csrf_token', csrf);
        const resposta = await fetch('../back-end/editar_movimentacao.php', {
            method: 'POST', credentials: 'same-origin', body: corpo,
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf }
        });
        const dados = await resposta.json().catch(() => ({ sucesso: false, mensagem: 'Resposta inválida do servidor.' }));
        if (!resposta.ok || !dados.sucesso) throw new Error(dados.mensagem || 'Não foi possível excluir.');
        await recarregar();
        avisarOutrasAbas('movimentacao');
        return true;
    }

    diaLista.addEventListener('click', async event => {
        const editar = event.target.closest('[data-editar-mov]');
        const excluir = event.target.closest('[data-excluir-mov]');
        if (editar) {
            const mov = buscarMov(editar.dataset.editarMov);
            if (mov) abrirModal(isoDia(mov.dia), mov);
        } else if (excluir) {
            excluir.disabled = true;
            try { await excluirMov(excluir.dataset.excluirMov); }
            catch (erro) { alert(erro.message); }
            finally { excluir.disabled = false; }
        }
    });

    btnExcluirMov.addEventListener('click', async () => {
        if (!movId.value) return;
        btnExcluirMov.disabled = true;
        try { if (await excluirMov(movId.value)) fecharModal(); }
        catch (erro) { movErro.textContent = erro.message; }
        finally { btnExcluirMov.disabled = false; }
    });

    /* ---------- Atualização automática ---------- */
    let canal = null;
    try { canal = new BroadcastChannel(CANAL); } catch (_) { canal = null; }
    function avisarOutrasAbas(tipo) {
        const mensagem = { tipo, em: Date.now() };
        if (canal) canal.postMessage(mensagem);
        try { localStorage.setItem(CANAL, JSON.stringify(mensagem)); } catch (_) { /* armazenamento indisponível */ }
    }
    let agendado = null;
    const recarregarEmBreve = () => { clearTimeout(agendado); agendado = setTimeout(recarregar, 250); };
    if (canal) canal.addEventListener('message', recarregarEmBreve);
    window.addEventListener('storage', event => { if (event.key === CANAL) recarregarEmBreve(); });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && Date.now() - estado.ultimaCarga > 30000) recarregar();
    });
    setInterval(() => {
        if (document.visibilityState === 'visible' && modal.hidden) recarregar();
    }, 60000);
})();
</script>




    <!-- Widget de Acessibilidade — integrado em todas as páginas -->
    <script src="../JS/acessibilidade.js" defer></script>
    <script src="../JS/liquid-glass.js?v=111" defer></script>
<?php include '../suporte-ia/chatbot-widget.php'; ?>
</body>
</html>

