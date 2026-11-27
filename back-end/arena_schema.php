<?php
/**
 * Schema do AFDIS Arena integrado ao PTCC.
 * O banco novo já recebe este conteúdo em educacaofinanceira.sql;
 * esta rotina apenas torna a atualização automática e idempotente
 * para instalações que já tinham o banco antigo.
 */
function arenaSchemaTables(): array
{
    return ['arena_users','arena_modules','arena_lessons','arena_exercises','arena_progress','arena_comments','arena_comment_votes','arena_activities','arena_active_items'];
}

function arenaSchemaReady(PDO $pdo): bool
{
    $tables = arenaSchemaTables();
    $marks = implode(',', array_fill(0, count($tables), '?'));
    $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ($marks)");
    $q->execute($tables);
    return (int) $q->fetchColumn() === count($tables);
}

function arenaSchemaMessage(): string
{
    return 'A área de aprendizado ainda não foi instalada. Importe o arquivo educacaofinanceira.sql no banco educacaofinanceira e recarregue esta página.';
}

function ensureArenaSchema(PDO $pdo): void
{
    $ddl = [
        "CREATE TABLE IF NOT EXISTS arena_users (id INT NOT NULL AUTO_INCREMENT, user_id INT NOT NULL, name VARCHAR(120) NOT NULL DEFAULT 'Jogador', xp INT NOT NULL DEFAULT 0, coins INT NOT NULL DEFAULT 0, streak INT NOT NULL DEFAULT 0, best_streak INT NOT NULL DEFAULT 0, last_visit DATE NULL, last_checkin DATE NULL, freeze_count INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), UNIQUE KEY uq_arena_user_ptcc (user_id), KEY idx_arena_users_user (user_id), CONSTRAINT fk_arena_users_ptcc FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS arena_modules (id INT NOT NULL AUTO_INCREMENT, title VARCHAR(180) NOT NULL, subtitle VARCHAR(255) NOT NULL, position INT NOT NULL, PRIMARY KEY (id), UNIQUE KEY uq_arena_modules_position (position)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS arena_lessons (id INT NOT NULL AUTO_INCREMENT, module_id INT NOT NULL, title VARCHAR(180) NOT NULL, duration VARCHAR(20) NOT NULL, xp INT NOT NULL DEFAULT 10, position INT NOT NULL, PRIMARY KEY (id), UNIQUE KEY uq_arena_lessons_position (module_id,position), KEY idx_arena_lessons_module (module_id), CONSTRAINT fk_arena_lessons_module FOREIGN KEY (module_id) REFERENCES arena_modules(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS arena_exercises (id INT NOT NULL AUTO_INCREMENT, lesson_id INT NOT NULL, question TEXT NOT NULL, options JSON NOT NULL, answer TINYINT NOT NULL, PRIMARY KEY (id), UNIQUE KEY uq_arena_exercise_question (lesson_id,question(191)), KEY idx_arena_exercises_lesson (lesson_id), CONSTRAINT fk_arena_exercises_lesson FOREIGN KEY (lesson_id) REFERENCES arena_lessons(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS arena_progress (arena_user_id INT NOT NULL, lesson_id INT NOT NULL, kind ENUM('lesson','exercise') NOT NULL, completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (arena_user_id,lesson_id,kind), KEY idx_arena_progress_lesson (lesson_id), CONSTRAINT fk_arena_progress_user FOREIGN KEY (arena_user_id) REFERENCES arena_users(id) ON DELETE CASCADE, CONSTRAINT fk_arena_progress_lesson FOREIGN KEY (lesson_id) REFERENCES arena_lessons(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS arena_comments (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, arena_user_id INT NOT NULL, lesson_id INT NULL, author VARCHAR(120) NOT NULL, body VARCHAR(500) NOT NULL, likes INT NOT NULL DEFAULT 0, dislikes INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_arena_comments_lesson (lesson_id), CONSTRAINT fk_arena_comments_user FOREIGN KEY (arena_user_id) REFERENCES arena_users(id) ON DELETE CASCADE, CONSTRAINT fk_arena_comments_lesson FOREIGN KEY (lesson_id) REFERENCES arena_lessons(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS arena_comment_votes (comment_id BIGINT UNSIGNED NOT NULL, arena_user_id INT NOT NULL, vote TINYINT NOT NULL, PRIMARY KEY (comment_id,arena_user_id), CONSTRAINT fk_arena_votes_comment FOREIGN KEY (comment_id) REFERENCES arena_comments(id) ON DELETE CASCADE, CONSTRAINT fk_arena_votes_user FOREIGN KEY (arena_user_id) REFERENCES arena_users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS arena_activities (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, arena_user_id INT NOT NULL, label VARCHAR(180) NOT NULL, xp INT NOT NULL DEFAULT 0, coins INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_arena_activities_user_date (arena_user_id,created_at), CONSTRAINT fk_arena_activities_user FOREIGN KEY (arena_user_id) REFERENCES arena_users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS arena_active_items (arena_user_id INT NOT NULL, item_id VARCHAR(50) NOT NULL, activated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NULL, PRIMARY KEY (arena_user_id,item_id), KEY idx_arena_items_expiration (expires_at), CONSTRAINT fk_arena_items_user FOREIGN KEY (arena_user_id) REFERENCES arena_users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($ddl as $statement) $pdo->exec($statement);

    $pdo->exec("INSERT IGNORE INTO arena_modules (id,title,subtitle,position) VALUES
        (1,'Fundamentos de Investimentos','Construa uma base sólida para tomar decisões financeiras.',1),
        (2,'Análise Técnica','Leia riscos, tendências e movimentos do mercado com responsabilidade.',2),
        (3,'Valuation e Carteira','Aprenda a comparar ativos e montar uma carteira consciente.',3)");
    $pdo->exec("INSERT IGNORE INTO arena_lessons (id,module_id,title,duration,xp,position) VALUES
        (1,1,'Introdução ao Mundo dos Investimentos','12:30',10,1),(2,1,'Tipos de Ativos Financeiros','18:45',10,2),(3,1,'Risco e Retorno','22:10',10,3),
        (4,2,'Montando sua Carteira Inicial','15:20',10,1),(5,2,'Gráficos e Tendências','14:50',10,2),(6,2,'Indicadores Técnicos','20:10',10,3),
        (7,3,'Suporte e Resistência','17:30',10,1),(8,3,'Padrões de Candlestick','25:00',10,2),(9,3,'O que é Valuation?','16:40',10,3)");
    // Trilha "Curso de Investimentos": 5 videoaulas do YouTube, abertas fora do site, na ordem do curso.
    $hasVideoColumn = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='arena_lessons' AND column_name='video_url'")->fetchColumn();
    if ($hasVideoColumn === 0) {
        $pdo->exec("ALTER TABLE arena_lessons ADD COLUMN video_url VARCHAR(255) NULL AFTER title");
    }
    $pdo->exec("UPDATE arena_modules SET title='Curso de Investimentos', subtitle='Do porquê investir até a renda fixa, uma aula de cada vez.' WHERE id=1");
    $videoLessons = [
        // id, título, duração, posição no módulo 1, id do vídeo no YouTube
        [1,  'Por que investir?',       '8:08',  1, 'KjTUcj-Bp0o'],
        [2,  'Indicadores e Índices',   '14:39', 2, 'hI6nDUsCbPc'],
        [3,  'O Mercado Financeiro',    '7:19',  3, 'DogNkkNNv5s'],
        [10, 'Risco & Retorno',         '9:06',  4, 'y6TsvrLVEA8'],
        [11, 'Renda Fixa',              '8:01',  5, 'lYY90AWRGWA'],
    ];
    $q = $pdo->prepare('INSERT INTO arena_lessons (id,module_id,title,video_url,duration,xp,position) VALUES (?,1,?,?,?,10,?)
        ON DUPLICATE KEY UPDATE module_id=1,title=VALUES(title),video_url=VALUES(video_url),duration=VALUES(duration),position=VALUES(position)');
    foreach ($videoLessons as [$id, $title, $duration, $position, $youtubeId]) {
        $q->execute([$id, $title, 'https://www.youtube.com/watch?v=' . $youtubeId, $duration, $position]);
    }

    // Exercícios de cada videoaula (pergunta, alternativas, índice da correta).
    $videoQuestions = [
        1 => [
            ['Qual é o principal motivo para investir em vez de deixar o dinheiro parado?', ['Garantir que o dinheiro nunca oscile', 'Proteger o poder de compra da inflação e fazer o patrimônio crescer', 'Evitar ter que pagar impostos', 'Poder gastar mais no cartão de crédito'], 1],
            ['O que são juros compostos?', ['Juros cobrados apenas sobre o valor inicial', 'Uma taxa fixa cobrada pelo banco todo mês', 'Juros calculados sobre o valor inicial somado aos rendimentos já acumulados', 'Juros que só existem em empréstimos'], 2],
            ['Por que começar a investir cedo faz tanta diferença?', ['Porque o tempo potencializa o efeito dos juros compostos', 'Porque investimentos só aceitam pessoas jovens', 'Porque o risco é zero no começo', 'Porque não há inflação nos primeiros anos'], 0],
            ['O que é recomendado ter antes de começar a investir em ativos de maior risco?', ['Um empréstimo para investir mais', 'Todo o dinheiro aplicado em ações', 'Cartões de crédito com limite alto', 'Orçamento organizado e uma reserva de emergência'], 3],
            ['Qual atitude combina com um investidor consciente?', ['Investir seguindo apenas dicas de redes sociais', 'Definir objetivos e prazos para cada dinheiro investido', 'Resgatar tudo sempre que o mercado cai', 'Escolher o investimento que mais subiu no último mês'], 1],
        ],
        2 => [
            ['O que o IPCA mede?', ['A inflação oficial do Brasil, calculada pelo IBGE', 'O lucro médio das empresas da bolsa', 'A taxa de juros entre bancos', 'A cotação do dólar'], 0],
            ['O que é a taxa Selic?', ['O índice que reajusta os aluguéis', 'Uma taxa cobrada pelas corretoras', 'A taxa básica de juros da economia, definida pelo Copom', 'O rendimento fixo da poupança'], 2],
            ['O CDI é muito usado como referência para:', ['Medir a variação do preço dos alimentos', 'A rentabilidade de investimentos de renda fixa pós-fixados', 'Calcular o salário mínimo', 'Definir o preço das ações'], 1],
            ['O Ibovespa representa:', ['A inflação dos últimos 12 meses', 'A taxa de câmbio do real', 'O total de impostos arrecadados', 'O desempenho médio das ações mais negociadas na B3'], 3],
            ['Quando a Selic sobe, o que costuma acontecer?', ['Os investimentos de renda fixa pós-fixados tendem a render mais', 'A inflação acaba imediatamente', 'As ações sempre se valorizam', 'Os empréstimos ficam mais baratos'], 0],
        ],
        3 => [
            ['Qual é a função do mercado financeiro?', ['Definir os preços dos produtos no supermercado', 'Conectar quem tem dinheiro sobrando a quem precisa de recursos', 'Emitir o dinheiro em papel', 'Garantir lucro a todos os investidores'], 1],
            ['Qual órgão regula e fiscaliza o mercado de capitais no Brasil?', ['A Receita Federal', 'O IBGE', 'A CVM (Comissão de Valores Mobiliários)', 'O Procon'], 2],
            ['O que é a B3?', ['A bolsa de valores do Brasil', 'Um banco público de varejo', 'Um título do Tesouro', 'Um índice de inflação'], 0],
            ['Qual é o papel de uma corretora de valores?', ['Garantir que o investidor não tenha prejuízo', 'Definir a taxa Selic', 'Fiscalizar os bancos', 'Intermediar o acesso do investidor aos produtos e à bolsa'], 3],
            ['Qual é uma das funções do Banco Central?', ['Vender ações das empresas', 'Executar a política monetária e supervisionar o sistema bancário', 'Administrar as corretoras privadas', 'Pagar dividendos aos investidores'], 1],
        ],
        10 => [
            ['Qual é a relação mais comum entre risco e retorno?', ['Quanto maior o retorno esperado, maior tende a ser o risco', 'Investimentos de maior retorno nunca têm risco', 'Risco e retorno não têm relação', 'Quanto menor o risco, maior o retorno'], 0],
            ['O que é risco de liquidez?', ['O risco de a empresa dar lucro demais', 'O risco de a inflação cair', 'A dificuldade de vender o ativo rapidamente sem perder valor', 'O risco de o banco fechar no fim de semana'], 2],
            ['O que é risco de crédito?', ['A chance de o preço da ação subir', 'A chance de o emissor não pagar o que deve ao investidor', 'O limite do cartão de crédito', 'A variação diária do dólar'], 1],
            ['O risco de mercado está ligado a:', ['Erros de digitação na corretora', 'Esquecer a senha do aplicativo', 'Falta de internet', 'Oscilações de preço causadas por juros, câmbio e economia'], 3],
            ['Como a diversificação ajuda o investidor?', ['Elimina totalmente qualquer risco', 'Garante o maior retorno possível', 'Reduz o impacto de um único ativo ruim sobre a carteira', 'Dispensa acompanhar os investimentos'], 2],
        ],
        11 => [
            ['O que caracteriza um investimento de renda fixa?', ['As regras de remuneração são definidas no momento da aplicação', 'O retorno depende só do lucro de uma empresa', 'O valor nunca pode ser resgatado', 'Não existe nenhum tipo de risco'], 0],
            ['Ao investir em um CDB, você está:', ['Comprando uma parte da empresa', 'Emprestando dinheiro para um banco', 'Emprestando dinheiro ao governo federal', 'Comprando moeda estrangeira'], 1],
            ['Até quanto o FGC garante por CPF em cada instituição?', ['R$ 50 mil', 'R$ 1 milhão', 'Não há garantia', 'R$ 250 mil'], 3],
            ['O que são os títulos do Tesouro Direto?', ['Ações de bancos públicos', 'Cotas de fundos imobiliários', 'Títulos públicos emitidos pelo governo federal', 'Criptomoedas do governo'], 2],
            ['Qual é uma vantagem da LCI e da LCA para pessoa física?', ['São isentas de Imposto de Renda', 'Têm liquidez diária garantida sempre', 'Rendem sempre mais que a bolsa', 'Não possuem prazo de carência'], 0],
        ],
    ];
    $questions = [
        ['Qual é a primeira etapa antes de escolher um investimento?', ['Definir objetivo, prazo e tolerância a risco', 'Seguir a indicação mais comentada', 'Escolher sempre o ativo que mais subiu', 'Investir sem montar orçamento'], 0],
        ['Qual atitude ajuda a montar uma reserva de emergência?', ['Usar ativos de alta liquidez e baixo risco', 'Concentrar tudo em criptomoedas', 'Escolher apenas ativos sem resgate', 'Investir somente em ações'], 0],
        ['O que é diversificação de carteira?', ['Distribuir recursos entre ativos e classes diferentes', 'Comprar o mesmo ativo em várias corretoras', 'Colocar tudo no investimento mais rentável', 'Manter todo o dinheiro parado'], 0],
        ['Se a inflação sobe e o dinheiro fica parado, o que pode ocorrer?', ['O poder de compra pode diminuir', 'O saldo nominal aumenta sozinho', 'O dinheiro passa a render automaticamente', 'O risco desaparece'], 0],
        ['O que representa a liquidez de um investimento?', ['A facilidade e a rapidez para transformar o ativo em dinheiro', 'A garantia de lucro diário', 'O tamanho da empresa emissora', 'A quantidade de dividendos'], 0],
        ['Qual é uma diferença importante entre rentabilidade nominal e real?', ['A real considera o efeito da inflação', 'A nominal sempre é menor', 'A real ignora custos e inflação', 'Não existe diferença'], 0],
        ['O que é volatilidade?', ['A intensidade das oscilações de preço de um ativo', 'A certeza de receber juros', 'O prazo de vencimento de uma conta', 'A taxa de câmbio fixa'], 0],
        ['Sobre criptomoedas, qual afirmação é mais responsável?', ['Podem ter alta volatilidade e exigem gestão de risco', 'São sempre protegidas pelo FGC', 'Não sofrem oscilações', 'Garantem retorno positivo'], 0],
        ['O que é uma stablecoin?', ['Um criptoativo projetado para acompanhar o valor de uma referência', 'Uma ação de empresa estatal', 'Um título público brasileiro', 'Uma moeda sem qualquer risco'], 0],
        ['Por que não se deve compartilhar a chave privada de uma carteira cripto?', ['Quem a possui pode controlar os ativos', 'Ela serve apenas para receber promoções', 'Ela reduz a inflação', 'Ela garante lucro'], 0],
    ];
    $pdo->exec("DELETE FROM arena_exercises");
    $q = $pdo->prepare('INSERT INTO arena_exercises (lesson_id,question,options,answer) VALUES (?,?,?,?)');
    $lessonIds = $pdo->query('SELECT id FROM arena_lessons ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($lessonIds as $lessonId) foreach (($videoQuestions[(int) $lessonId] ?? $questions) as [$question, $options, $answer]) $q->execute([(int) $lessonId, $question, json_encode($options, JSON_UNESCAPED_UNICODE), $answer]);
}
