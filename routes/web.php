<?php

// As rotas ficam separadas pelo nível de acesso. Cada arquivo tem um único grupo de
// middleware, então uma rota nova já nasce com a proteção do arquivo onde for colocada:
//
//   web/publico.php    -> sem login (site, cadastro, verificação da carteirinha)
//   web/associado.php  -> login, qualquer perfil (o controller confere se o dado é do próprio associado)
//   web/admin.php      -> login + admin ou moderador (e um bloco só para admin)
//   web/financeiro.php -> login + admin ou financeiro
//   web/diretoria.php  -> login + admin
//   web/protocolo.php  -> equipe (o setor define o acesso), configuração (presidentes/admin), associado (os próprios)
//   web/assinaturas.php -> gestores (presidentes, admin, moderador, financeiro); signatários veem e assinam os seus
//   web/conselho.php   -> login + presidente, admin, financeiro ou Conselho Fiscal (prestação de contas)
//   web/juridico.php   -> equipe do Jurídico; triagem pública pelo link
//   web/votacao.php    -> gestão (Comissão Eleitoral, presidente, admin); eleitor (associado logado ou CPF + código)
//   web/atendimento.php -> atendimento por WhatsApp (equipe; o setor define o acesso), configuração (presidentes/admin)
//   web/ia.php         -> inteligência artificial: configuração (presidentes/admin), assistente e conector (equipe)
//   web/documentos.php -> declarações do associado (pede e baixa) e caixa de autorização (Presidência e diretor responsável)
//
// O teste tests/Feature/RotasProtegidasTest.php falha se uma rota ficar sem proteção
// sem estar na lista de rotas públicas.

require __DIR__ . '/web/publico.php';
require __DIR__ . '/web/associado.php';
require __DIR__ . '/web/admin.php';
require __DIR__ . '/web/financeiro.php';
require __DIR__ . '/web/diretoria.php';
require __DIR__ . '/web/conselho.php';
require __DIR__ . '/web/assinaturas.php';
require __DIR__ . '/web/protocolo.php';
require __DIR__ . '/web/juridico.php';
require __DIR__ . '/web/documentos.php';
require __DIR__ . '/web/ia.php';
require __DIR__ . '/web/minha-area.php';
require __DIR__ . '/web/votacao.php';
require __DIR__ . '/web/atendimento.php';
