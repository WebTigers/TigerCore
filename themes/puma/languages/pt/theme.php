<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * PUMA theme — public chrome strings (Portuguese).
 */
return [
    'theme.nav.docs'      => 'Docs',
    'theme.nav.github'    => 'GitHub',

    'theme.search.placeholder' => 'Pesquisar…',
    'theme.auth.dashboard'     => 'Painel',
    'theme.auth.account'       => 'Minha conta',
    'theme.auth.signup'        => 'Cadastrar-se',
    'theme.auth.signin'        => 'Entrar',


    'theme.footer.tagline' => 'a plataforma SaaS nativa de IA. Seja dono do negócio que sua IA constrói.',
    'theme.footer.privacy' => 'Privacidade',
    'theme.footer.terms'   => 'Termos',
    'theme.footer.github'  => 'GitHub',
    'theme.footer.home'    => 'Início',

    // ------------------------------------------------------------------
    // Interface do painel administrativo (shell compartilhado)
    // ------------------------------------------------------------------

    'theme.a11y.skip_to_content' => 'Ir para o conteúdo',
    'theme.a11y.toggle_nav'      => 'Mostrar ou ocultar a navegação',
    'theme.a11y.main_nav'        => 'Navegação principal',
    'theme.a11y.sidebar_nav'     => 'Navegação lateral',
    'theme.a11y.primary_nav'     => 'Navegação principal',

    'theme.action.save' => 'Salvar',
    'theme.action.copy' => 'Copiar',

    'theme.admin.title'         => 'Administração do Tiger',
    'theme.admin.site'          => 'Site',
    'theme.a11y.view_site'      => 'Ver o site (abre numa nova aba)',
    'theme.admin.navigation'    => 'Navegação',
    'theme.admin.nav_filter.placeholder' => 'Filtrar menu…',
    'theme.admin.nav_filter.label'       => 'Filtrar o menu',
    'theme.admin.nav_filter.clear'       => 'Limpar filtro',
    'theme.admin.nav_filter.empty'       => 'Nenhum item do menu corresponde',
    'theme.admin.guest'         => 'Visitante',
    'theme.admin.user_fallback' => 'Usuário',
    'theme.search.label'        => 'Pesquisar',

    'theme.admin.alerts'                    => 'Alertas',
    'theme.admin.alert.user_locked'         => 'Usuário bloqueado',
    'theme.admin.alert.connection_restored' => 'Conexão restabelecida',
    'theme.admin.time.minutes_ago'          => 'há %d minutos',
    'theme.admin.time.hour_ago'             => 'há %d hora',
    'theme.admin.view_all'                  => 'Ver tudo',

    'theme.admin.menu.profile'     => 'Meu perfil',
    'theme.admin.menu.two_factor'  => 'Autenticação em duas etapas',
    'theme.admin.menu.lock_screen' => 'Bloquear a tela',
    'theme.admin.menu.sign_out'    => 'Sair',

    'theme.aside.label'       => 'Painel do assistente',
    'theme.aside.activity'    => 'Atividade',
    'theme.aside.placeholder' => 'Este painel opcional aparece quando uma view define %s. Coloque aqui widgets contextuais: atividade recente, ajuda embutida, filtros.',

    'theme.agent.label'             => 'Agente de IA',
    'theme.agent.title'             => 'Agente',
    'theme.agent.model'             => 'Modelo',
    'theme.agent.new_chat'          => 'Nova conversa',
    'theme.agent.drop_files'        => 'Solte os arquivos para anexar',
    'theme.agent.empty'             => 'Comece uma conversa — o agente age com as suas permissões.',
    'theme.agent.input_placeholder' => 'Peça ao agente para criar, alterar ou explicar alguma coisa…',
    'theme.agent.attach'            => 'Anexar um arquivo',
    'theme.agent.mode_title'        => 'Nível de automação',
    'theme.agent.send'              => 'Enviar',
    'theme.agent.open'              => 'Abrir o agente de IA',

    'theme.switcher.language'    => 'Idioma',
    'theme.switcher.theme'       => 'Tema',
    'theme.switcher.browser'     => 'Navegador',
    'theme.switcher.light'       => 'Claro',
    'theme.switcher.dark'        => 'Escuro',
    'theme.switcher.skin'        => 'Skin',
    'theme.switcher.skin_title'  => 'Skin (prévia ao vivo)',
    'theme.switcher.skin_header' => 'Skin — prévia ao vivo',
    'theme.switcher.custom'      => 'Personalizado',

    'theme.consent.label'      => 'Consentimento de cookies',
    'theme.consent.learn_more' => 'Saiba mais',
    'theme.consent.gpc'        => 'Global Privacy Control detectado — você está fora da análise de dados e do compartilhamento.',

    'theme.auth.title_default' => 'Entrar — Tiger',

    // Os nomes dos controles do cPanel / Plesk ficam EM INGLÊS de propósito: é assim que o usuário
    // os encontra na tela do cPanel ou do Plesk.
    'theme.cron.title'               => 'Como configurar o Cron',
    'theme.cron.status.real.title'   => 'Há um cron real em execução.',
    'theme.cron.status.real.body'    => 'O Tiger recebeu sinal do cron do seu servidor nos últimos minutos — os agendamentos rodam na hora certa.',
    'theme.cron.status.pseudo.title' => 'O pseudo-cron no estilo do WordPress está ativo.',
    'theme.cron.status.pseudo.body'  => 'Nenhum cron real foi detectado, então as tarefas agendadas dependem do <em>tráfego do site</em> — serve para começar, mas um site parado pode rodar as tarefas atrasadas. Adicione um cron real abaixo para um agendamento confiável e pontual.',
    'theme.cron.status.none.title'   => 'Nenhum cron está em execução.',
    'theme.cron.status.none.body'    => 'Tanto o cron real quanto a alternativa movida a tráfego estão desligados — as tarefas agendadas não vão rodar até você configurar um abaixo.',
    'theme.cron.command_label'       => 'Seu comando de cron',
    'theme.cron.every_minute_note'   => 'Rode-o <strong>a cada minuto</strong> (<code>* * * * *</code>) — o Tiger decide internamente quais tarefas estão vencidas, então um cron por minuto é barato e mantém tudo em dia.',
    'theme.cron.tab.cli'             => 'Linha de comando',
    'theme.cron.tab.claude'          => 'Deixe o Claude Code fazer',
    'theme.cron.cpanel.step1'        => 'No cPanel, abra <strong>Advanced → Cron Jobs</strong>.',
    'theme.cron.cpanel.step2'        => 'Em <em>Add New Cron Job</em>, defina <strong>Common Settings</strong> como <strong>Once Per Minute</strong> (<code>* * * * *</code>).',
    'theme.cron.cpanel.step3'        => 'Cole o comando acima em <strong>Command</strong>.',
    'theme.cron.cpanel.step4'        => 'Clique em <strong>Add New Cron Job</strong>. Pronto — este cartão fica verde em um ou dois minutos.',
    'theme.cron.cpanel.php_path'     => 'Se o <code>php</code> não for encontrado, use o caminho completo do PHP da sua hospedagem (por exemplo <code>/usr/local/bin/ea-php82</code>) no lugar de <code>php</code>.',
    'theme.cron.plesk.step1'         => 'No Plesk, abra <strong>Websites &amp; Domains → Scheduled Tasks</strong> para o seu domínio.',
    'theme.cron.plesk.step2'         => 'Clique em <strong>Add Task</strong> e escolha <strong>Run a command</strong>.',
    'theme.cron.plesk.step3'         => 'Defina <strong>Run</strong> como <strong>Cron style</strong> e informe <code>* * * * *</code>.',
    'theme.cron.plesk.step4'         => 'Cole o comando acima e então clique em <strong>OK</strong> / <strong>Run Now</strong> para testar.',
    'theme.cron.cli.intro'           => 'Conecte-se ao servidor por SSH e edite o crontab:',
    'theme.cron.cli.add'             => 'Adicione esta linha e salve:',
    'theme.cron.claude.intro'        => 'Deixe o Claude Code (ou qualquer acesso shell a este servidor) fazer isso por você — é só pedir:',
    'theme.cron.claude.prompt'       => 'Adicione um cron por minuto que execute:',
    'theme.cron.claude.note'         => 'O Claude Code vai adicionar a entrada no crontab e confirmar. Até lá, o pseudo-cron movido a tráfego mantém as coisas andando.',

    'theme.schedule.frequency'         => 'Frequência',
    'theme.schedule.time'              => 'Horário',
    'theme.schedule.day_of_week'       => 'Dia da semana',
    'theme.schedule.day_of_month'      => 'Dia do mês',
    'theme.schedule.enabled'           => 'Ativado',
    'theme.schedule.freq.every_minute' => 'A cada minuto',
    'theme.schedule.freq.every_5_min'  => 'A cada 5 minutos',
    'theme.schedule.freq.every_15_min' => 'A cada 15 minutos',
    'theme.schedule.freq.hourly'       => 'A cada hora',
    'theme.schedule.freq.daily'        => 'Todo dia',
    'theme.schedule.freq.weekly'       => 'Toda semana',
    'theme.schedule.freq.monthly'      => 'Todo mês',
    'theme.schedule.day.sunday'        => 'Domingo',
    'theme.schedule.day.monday'        => 'Segunda-feira',
    'theme.schedule.day.tuesday'       => 'Terça-feira',
    'theme.schedule.day.wednesday'     => 'Quarta-feira',
    'theme.schedule.day.thursday'      => 'Quinta-feira',
    'theme.schedule.day.friday'        => 'Sexta-feira',
    'theme.schedule.day.saturday'      => 'Sábado',
];
