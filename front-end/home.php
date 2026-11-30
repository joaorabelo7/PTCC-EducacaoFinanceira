<?php

require_once __DIR__ . '/../back-end/seguranca.php';

iniciar_sessao_segura();

require_once("../back-end/conexao.php");

$tema = 'escuro';

if (isset($_SESSION['id'])) {
    try {
        $stmt = $pdo->prepare("SELECT tema FROM usuarios WHERE id = ?");
        $stmt->execute([$_SESSION['id']]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($usuario && in_array($usuario['tema'], ['claro', 'escuro'], true)) {
            $tema = $usuario['tema'];
        }
    } catch (PDOException $e) {
        $tema = 'escuro';
    }
}

$logado = isset($_SESSION['id']);

/* Páginas restritas levam ao login quando o visitante não está autenticado. */
function link_restrito(string $destino, string $login = 'login.php'): string
{
    global $logado;
    return htmlspecialchars($logado ? $destino : $login, ENT_QUOTES, 'UTF-8');
}

$linkEducacao   = link_restrito('aprendizado.php?entrada=1');
$linkComunidade = link_restrito('comunidade.php?terms=1', 'login.php?next=community');

?>
<!DOCTYPE html>
<html lang="pt-BR" class="<?= htmlspecialchars($tema, ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AFDE</title>

    <!-- Fonte -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&display=swap" rel="stylesheet">

    <!-- CSS -->
    <link rel="stylesheet" href="../css/style.css?v=104">
    <link rel="stylesheet" href="../css/home.css?v=2">

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="../img/favicon.png">

    <link rel="stylesheet" href="../css/liquid-glass.css?v=111">
</head>
<body>

    <?php include 'navbar.php'; ?>

    <main>

        <!-- =====================================================
             HERO
        ====================================================== -->
        <section id="inicio" class="hero">
            <div class="hero_container">

                <div class="hero_content">
                    <span class="tag">Plataforma de Educação Financeira</span>

                    <h1>Aprenda, pratique e evolua nas suas finanças</h1>

                    <p>
                        Trilhas de aprendizado personalizadas, exercícios gamificados,
                        ferramentas para organizar seu dinheiro e uma comunidade
                        para trocar experiências — tudo em um só lugar.
                    </p>

                    <div class="hero_buttons">
                        <?php if ($logado): ?>
                            <a href="<?= $linkEducacao ?>" class="btn_primary">Continuar Aprendendo</a>
                            <a href="<?= $linkComunidade ?>" class="btn_secondary">Ir para a Comunidade</a>
                        <?php else: ?>
                            <a href="cadastro.php" class="btn_primary">Criar Conta</a>
                            <a href="login.php" class="btn_secondary">Entrar</a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hero_card">
                    <div class="card_dashboard home_hero_menu">
                        <span class="home_hero_label">O que você encontra aqui</span>

                        <a href="<?= $linkEducacao ?>" class="home_hero_item">
                            <i class="fa-solid fa-graduation-cap" aria-hidden="true"></i>
                            <div>
                                <strong>Educação</strong>
                                <span>Diagnóstico, videoaulas e exercícios</span>
                            </div>
                        </a>

                        <a href="<?= $linkComunidade ?>" class="home_hero_item">
                            <i class="fa-solid fa-users" aria-hidden="true"></i>
                            <div>
                                <strong>Comunidade</strong>
                                <span>Publicações, grupos e mensagens</span>
                            </div>
                        </a>

                        <a href="#ferramentas" class="home_hero_item">
                            <i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i>
                            <div>
                                <strong>Ferramentas</strong>
                                <span>Calculadora, carteira, calendário e analisador</span>
                            </div>
                        </a>

                        <a href="#investimentos" class="home_hero_item">
                            <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
                            <div>
                                <strong>Investimentos</strong>
                                <span>Renda fixa, renda variável e diversificação</span>
                            </div>
                        </a>
                    </div>
                </div>

            </div>
        </section>

        <!-- =====================================================
             COMO FUNCIONA
        ====================================================== -->
        <section class="section_dark como_funciona">
            <div class="section_title">
                <h2>Como funciona</h2>
                <p>Uma jornada pensada para quem está começando — ou recomeçando.</p>
            </div>

            <div class="steps">
                <div class="step_card">
                    <div class="step_number">01</div>
                    <h3>Faça o diagnóstico</h3>
                    <p>Um teste rápido identifica seu nível e monta uma trilha adequada para você.</p>
                </div>

                <div class="step_card">
                    <div class="step_number">02</div>
                    <h3>Aprenda e pratique</h3>
                    <p>Assista às videoaulas, resolva os exercícios e acumule XP e moedas.</p>
                </div>

                <div class="step_card">
                    <div class="step_number">03</div>
                    <h3>Aplique e compartilhe</h3>
                    <p>Use as ferramentas no seu dia a dia e troque experiências na comunidade.</p>
                </div>
            </div>
        </section>

        <!-- =====================================================
             EDUCAÇÃO
        ====================================================== -->
        <section id="educacao" class="section_light">
            <div class="section_title">
                <span class="home_section_tag"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i> Educação</span>
                <h2>Aprender finanças pode ser divertido</h2>
                <p>Uma trilha gamificada que se adapta ao seu nível de conhecimento.</p>
            </div>

            <div class="cards_grid home_grid">
                <div class="info_card home_feature">
                    <i class="fa-solid fa-clipboard-check home_feature_icon" aria-hidden="true"></i>
                    <h3>Teste Diagnóstico</h3>
                    <p>Responda às questões e descubra seu nível e perfil de investidor antes de começar.</p>
                </div>

                <div class="info_card home_feature">
                    <i class="fa-solid fa-circle-play home_feature_icon" aria-hidden="true"></i>
                    <h3>Videoaulas</h3>
                    <p>Uma trilha de vídeos organizada passo a passo, do básico ao avançado.</p>
                </div>

                <div class="info_card home_feature">
                    <i class="fa-solid fa-pen-to-square home_feature_icon" aria-hidden="true"></i>
                    <h3>Exercícios</h3>
                    <p>Módulos de treino para fixar o conteúdo e colocar o que aprendeu à prova.</p>
                </div>

                <div class="info_card home_feature">
                    <i class="fa-solid fa-fire home_feature_icon" aria-hidden="true"></i>
                    <h3>XP, moedas e ofensiva</h3>
                    <p>Ganhe XP, mantenha sua ofensiva diária e troque moedas por itens na loja.</p>
                </div>
            </div>

            <div class="home_section_action">
                <a href="<?= $linkEducacao ?>" class="btn_primary">
                    <?= $logado ? 'Ir para a Educação' : 'Começar minha trilha' ?>
                </a>
            </div>
        </section>

        <!-- =====================================================
             COMUNIDADE
        ====================================================== -->
        <section id="comunidade" class="section_dark">
            <div class="section_title">
                <span class="home_section_tag"><i class="fa-solid fa-users" aria-hidden="true"></i> Comunidade</span>
                <h2>Você não aprende sozinho</h2>
                <p>Compartilhe ideias, tire dúvidas e acompanhe a evolução de outras pessoas.</p>
            </div>

            <div class="cards_grid home_grid">
                <div class="info_card home_feature">
                    <i class="fa-solid fa-images home_feature_icon" aria-hidden="true"></i>
                    <h3>Publicações e stories</h3>
                    <p>Poste carrosséis, vídeos curtos e stories que ficam no ar por 24 horas.</p>
                </div>

                <div class="info_card home_feature">
                    <i class="fa-solid fa-video home_feature_icon" aria-hidden="true"></i>
                    <h3>Vídeos</h3>
                    <p>Envie seus vídeos e interaja com curtidas e comentários.</p>
                </div>

                <div class="info_card home_feature">
                    <i class="fa-solid fa-people-group home_feature_icon" aria-hidden="true"></i>
                    <h3>Grupos</h3>
                    <p>Crie ou participe de grupos com bate-papo e avisos sobre os temas que você curte.</p>
                </div>

                <div class="info_card home_feature">
                    <i class="fa-solid fa-comments home_feature_icon" aria-hidden="true"></i>
                    <h3>Amigos e mensagens</h3>
                    <p>Adicione amigos e converse em mensagens privadas, com envio de imagens.</p>
                </div>
            </div>

            <div class="home_section_action">
                <a href="<?= $linkComunidade ?>" class="btn_primary">
                    <?= $logado ? 'Abrir a Comunidade' : 'Entrar para participar' ?>
                </a>
            </div>
        </section>

        <!-- =====================================================
             FERRAMENTAS
        ====================================================== -->
        <section id="ferramentas" class="section_light">
            <div class="section_title">
                <span class="home_section_tag"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i> Ferramentas</span>
                <h2>Coloque o conhecimento em prática</h2>
                <p>Recursos para organizar, simular e entender o seu dinheiro.</p>
            </div>

            <div class="cards_grid home_grid">
                <a href="calculadora.php" class="info_card home_feature home_feature_link">
                    <i class="fa-solid fa-calculator home_feature_icon" aria-hidden="true"></i>
                    <h3>Calculadora</h3>
                    <p>Simule cenários e projeções para tomar decisões mais inteligentes.</p>
                </a>

                <a href="<?= link_restrito('carteira.php') ?>" class="info_card home_feature home_feature_link">
                    <i class="fa-solid fa-wallet home_feature_icon" aria-hidden="true"></i>
                    <h3>Carteira</h3>
                    <p>Acompanhe seus investimentos e veja sua evolução financeira.</p>
                </a>

                <a href="<?= link_restrito('calendario.php') ?>" class="info_card home_feature home_feature_link">
                    <i class="fa-solid fa-calendar-days home_feature_icon" aria-hidden="true"></i>
                    <h3>Calendário</h3>
                    <p>Registre movimentações por dia e consulte seu histórico mensal.</p>
                </a>

                <a href="<?= link_restrito('analisador.php') ?>" class="info_card home_feature home_feature_link">
                    <i class="fa-solid fa-file-invoice-dollar home_feature_icon" aria-hidden="true"></i>
                    <h3>Analisador de Gastos</h3>
                    <p>Envie seu extrato e descubra para onde seu dinheiro está indo.</p>
                </a>
            </div>
        </section>

        <!-- =====================================================
             INVESTIMENTOS
        ====================================================== -->
        <section id="investimentos" class="section_dark">
            <div class="section_title">
                <span class="home_section_tag"><i class="fa-solid fa-chart-line" aria-hidden="true"></i> Investimentos</span>
                <h2>Conheça os tipos de investimento</h2>
                <p>Entenda as principais alternativas para fazer seu patrimônio crescer.</p>
            </div>

            <div class="cards_grid">
                <div class="info_card">
                    <h3>Renda Fixa</h3>
                    <p>Segurança e previsibilidade para seu dinheiro.</p>
                    <a href="<?= link_restrito('investimentos_RendaFixa.php') ?>" class="btn_primary">Acessar Renda Fixa</a>
                </div>

                <div class="info_card">
                    <h3>Renda Variável</h3>
                    <p>Potencial de retorno superior no longo prazo.</p>
                    <a href="<?= link_restrito('investimentos_RendaVariavel.php') ?>" class="btn_primary">Acessar Renda Variável</a>
                </div>

                <div class="info_card">
                    <h3>Diversificação</h3>
                    <p>Distribua riscos e fortaleça sua carteira.</p>
                    <a href="<?= link_restrito('investimentos_Diversificacao.php') ?>" class="btn_primary">Acessar Diversificação</a>
                </div>
            </div>
        </section>

        <!-- =====================================================
             CTA FINAL
        ====================================================== -->
        <section class="cta">
            <div class="cta_content">
                <?php if ($logado): ?>
                    <h2>Sua próxima missão está esperando</h2>
                    <p>Mantenha sua ofensiva em dia e continue evoluindo na trilha.</p>
                    <a href="<?= $linkEducacao ?>" class="btn_primary">Continuar Aprendendo</a>
                <?php else: ?>
                    <h2>Comece hoje a transformar sua vida financeira</h2>
                    <p>Crie sua conta gratuitamente e tenha acesso à trilha de aprendizado, à comunidade e às ferramentas.</p>
                    <a href="cadastro.php" class="btn_primary">Criar Conta Gratuitamente</a>
                <?php endif; ?>
            </div>
        </section>

    </main>

    <!-- =====================================================
         FOOTER
    ====================================================== -->
    <footer>
        <div class="footer_container">
            <img class="footer_logo" src="../img/logo.png" alt="Logo AFDE">
            <p>© 2026 AFDE. Todos os direitos reservados.</p>
        </div>
    </footer>

    <!-- Widget de Acessibilidade — integrado em todas as páginas -->
    <script src="../JS/acessibilidade.js" defer></script>
    <script src="../JS/liquid-glass.js?v=111" defer></script>

    <?php include '../suporte-ia/chatbot-widget.php'; ?>

</body>
</html>
