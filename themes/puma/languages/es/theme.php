<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * PUMA theme — public chrome strings (Spanish).
 */
return [
    'theme.nav.docs'      => 'Docs',
    'theme.nav.github'    => 'GitHub',

    'theme.search.placeholder' => 'Buscar…',
    'theme.auth.dashboard'     => 'Panel',
    'theme.auth.account'       => 'Mi cuenta',
    'theme.auth.signup'        => 'Registrarse',
    'theme.auth.signin'        => 'Iniciar sesión',


    'theme.footer.tagline' => 'la plataforma SaaS nativa de IA. Sé dueño del negocio que crea tu IA.',
    'theme.footer.privacy' => 'Privacidad',
    'theme.footer.terms'   => 'Términos',
    'theme.footer.github'  => 'GitHub',
    'theme.footer.home'    => 'Inicio',

    // ------------------------------------------------------------------
    // Interfaz del panel de administración (shell compartido)
    // ------------------------------------------------------------------

    'theme.a11y.skip_to_content' => 'Ir al contenido',
    'theme.a11y.toggle_nav'      => 'Mostrar u ocultar la navegación',
    'theme.a11y.main_nav'        => 'Navegación principal',
    'theme.a11y.sidebar_nav'     => 'Navegación lateral',
    'theme.a11y.primary_nav'     => 'Navegación principal',

    'theme.action.save' => 'Guardar',
    'theme.action.copy' => 'Copiar',

    'theme.admin.title'         => 'Administración de Tiger',
    'theme.admin.site'          => 'Sitio',
    'theme.a11y.view_site'      => 'Ver el sitio (se abre en una pestaña nueva)',
    'theme.admin.navigation'    => 'Navegación',
    'theme.admin.nav_filter.placeholder' => 'Filtrar menú…',
    'theme.admin.nav_filter.label'       => 'Filtrar el menú',
    'theme.admin.nav_filter.clear'       => 'Borrar filtro',
    'theme.admin.nav_filter.empty'       => 'Ningún elemento del menú coincide',
    'theme.admin.guest'         => 'Invitado',
    'theme.admin.user_fallback' => 'Usuario',
    'theme.search.label'        => 'Buscar',

    'theme.admin.alerts'                    => 'Alertas',
    'theme.admin.alert.user_locked'         => 'Usuario bloqueado',
    'theme.admin.alert.connection_restored' => 'Conexión restablecida',
    'theme.admin.time.minutes_ago'          => 'hace %d minutos',
    'theme.admin.time.hour_ago'             => 'hace %d hora',
    'theme.admin.view_all'                  => 'Ver todo',

    'theme.admin.menu.profile'     => 'Mi perfil',
    'theme.admin.menu.two_factor'  => 'Verificación en dos pasos',
    'theme.admin.menu.lock_screen' => 'Bloquear pantalla',
    'theme.admin.menu.sign_out'    => 'Cerrar sesión',

    'theme.aside.label'       => 'Panel del asistente',
    'theme.aside.activity'    => 'Actividad',
    'theme.aside.placeholder' => 'Este panel opcional aparece cuando una vista define %s. Coloca aquí widgets contextuales: actividad reciente, ayuda en línea, filtros.',

    'theme.agent.label'             => 'Agente de IA',
    'theme.agent.title'             => 'Agente',
    'theme.agent.model'             => 'Modelo',
    'theme.agent.new_chat'          => 'Nueva conversación',
    'theme.agent.drop_files'        => 'Suelta los archivos para adjuntarlos',
    'theme.agent.empty'             => 'Inicia una conversación: el agente actúa con tus permisos.',
    'theme.agent.input_placeholder' => 'Pide al agente que construya, cambie o explique algo…',
    'theme.agent.attach'            => 'Adjuntar un archivo',
    'theme.agent.mode_title'        => 'Nivel de automatización',
    'theme.agent.send'              => 'Enviar',
    'theme.agent.open'              => 'Abrir el agente de IA',

    'theme.switcher.language'    => 'Idioma',
    'theme.switcher.theme'       => 'Tema',
    'theme.switcher.browser'     => 'Navegador',
    'theme.switcher.light'       => 'Claro',
    'theme.switcher.dark'        => 'Oscuro',
    'theme.switcher.skin'        => 'Skin',
    'theme.switcher.skin_title'  => 'Skin (vista previa en vivo)',
    'theme.switcher.skin_header' => 'Skin — vista previa en vivo',
    'theme.switcher.custom'      => 'Personalizado',

    'theme.consent.label'      => 'Consentimiento de cookies',
    'theme.consent.learn_more' => 'Más información',
    'theme.consent.gpc'        => 'Se ha detectado Global Privacy Control: estás excluido de la analítica y del intercambio de datos.',

    'theme.auth.title_default' => 'Iniciar sesión — Tiger',

    // Los nombres de los controles de cPanel / Plesk se dejan EN INGLÉS a propósito: el usuario los
    // busca tal cual en una pantalla de cPanel o Plesk en inglés.
    'theme.cron.title'               => 'Cómo configurar Cron',
    'theme.cron.status.real.title'   => 'Hay un cron real en marcha.',
    'theme.cron.status.real.body'    => 'Tiger recibió señal del cron de tu servidor en los últimos minutos: las tareas se ejecutan a tiempo.',
    'theme.cron.status.pseudo.title' => 'El pseudo-cron al estilo de WordPress está activo.',
    'theme.cron.status.pseudo.body'  => 'No se detectó un cron real, así que las tareas programadas dependen del <em>tráfico del sitio</em>: sirve para empezar, pero en un sitio con poco tráfico pueden ejecutarse tarde. Añade abajo un cron real para una programación fiable y puntual.',
    'theme.cron.status.none.title'   => 'No hay ningún cron en marcha.',
    'theme.cron.status.none.body'    => 'Tanto el cron real como el respaldo por tráfico están desactivados: las tareas programadas no se ejecutarán hasta que configures uno abajo.',
    'theme.cron.command_label'       => 'Tu comando de cron',
    'theme.cron.every_minute_note'   => 'Ejecútalo <strong>cada minuto</strong> (<code>* * * * *</code>): Tiger decide internamente qué tareas tocan, así que un cron por minuto es barato y lo mantiene todo puntual.',
    'theme.cron.tab.cli'             => 'Línea de comandos',
    'theme.cron.tab.claude'          => 'Que lo haga Claude Code',
    'theme.cron.cpanel.step1'        => 'En cPanel, abre <strong>Advanced → Cron Jobs</strong>.',
    'theme.cron.cpanel.step2'        => 'En <em>Add New Cron Job</em>, pon <strong>Common Settings</strong> en <strong>Once Per Minute</strong> (<code>* * * * *</code>).',
    'theme.cron.cpanel.step3'        => 'Pega el comando de arriba en <strong>Command</strong>.',
    'theme.cron.cpanel.step4'        => 'Haz clic en <strong>Add New Cron Job</strong>. Listo: esta tarjeta se pondrá verde en uno o dos minutos.',
    'theme.cron.cpanel.php_path'     => 'Si no se encuentra <code>php</code>, usa la ruta completa de PHP de tu proveedor (por ejemplo <code>/usr/local/bin/ea-php82</code>) en lugar de <code>php</code>.',
    'theme.cron.plesk.step1'         => 'En Plesk, abre <strong>Websites &amp; Domains → Scheduled Tasks</strong> para tu dominio.',
    'theme.cron.plesk.step2'         => 'Haz clic en <strong>Add Task</strong> y elige <strong>Run a command</strong>.',
    'theme.cron.plesk.step3'         => 'Pon <strong>Run</strong> en <strong>Cron style</strong> e introduce <code>* * * * *</code>.',
    'theme.cron.plesk.step4'         => 'Pega el comando de arriba y luego pulsa <strong>OK</strong> / <strong>Run Now</strong> para probarlo.',
    'theme.cron.cli.intro'           => 'Conéctate por SSH al servidor y edita el crontab:',
    'theme.cron.cli.add'             => 'Añade esta línea y guarda:',
    'theme.cron.claude.intro'        => 'Deja que Claude Code (o cualquier acceso por shell a este servidor) lo haga por ti; basta con pedírselo:',
    'theme.cron.claude.prompt'       => 'Añade un cron por minuto que ejecute:',
    'theme.cron.claude.note'         => 'Claude Code añadirá la entrada del crontab y lo confirmará. Mientras tanto, el pseudo-cron por tráfico mantiene todo en marcha.',

    'theme.schedule.frequency'         => 'Frecuencia',
    'theme.schedule.time'              => 'Hora',
    'theme.schedule.day_of_week'       => 'Día de la semana',
    'theme.schedule.day_of_month'      => 'Día del mes',
    'theme.schedule.enabled'           => 'Activado',
    'theme.schedule.freq.every_minute' => 'Cada minuto',
    'theme.schedule.freq.every_5_min'  => 'Cada 5 minutos',
    'theme.schedule.freq.every_15_min' => 'Cada 15 minutos',
    'theme.schedule.freq.hourly'       => 'Cada hora',
    'theme.schedule.freq.daily'        => 'Cada día',
    'theme.schedule.freq.weekly'       => 'Cada semana',
    'theme.schedule.freq.monthly'      => 'Cada mes',
    'theme.schedule.day.sunday'        => 'Domingo',
    'theme.schedule.day.monday'        => 'Lunes',
    'theme.schedule.day.tuesday'       => 'Martes',
    'theme.schedule.day.wednesday'     => 'Miércoles',
    'theme.schedule.day.thursday'      => 'Jueves',
    'theme.schedule.day.friday'        => 'Viernes',
    'theme.schedule.day.saturday'      => 'Sábado',
];
