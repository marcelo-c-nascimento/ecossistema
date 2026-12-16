<?php

/*
 * Carga inicial do Ecossistema da MarkCel (Etapa 2): os sistemas e os módulos que cada um tem.
 *
 * - "pede_administrador": na criação da empresa no sistema, o Ecossistema manda o nome e o
 *   e-mail do primeiro administrador (o convite).
 * - "liga_em": só para Subsistema (onde ele pode rodar). O item que é só Serviço pode ser ligado
 *   em qualquer item marcado como Sistema.
 * - Os módulos do Conectus são as chaves fixas do contrato da Etapa 2. Os de cada sistema também
 *   vêm do próprio sistema (Sistemas › o sistema › Módulos › Atualizar do sistema).
 * - O endereço e o segredo da API não entram aqui: são de cada ambiente, preenchidos na tela.
 */

return [
    'sistemas' => [
        ['codigo' => 'encorpus', 'nome' => 'Encorpus', 'descricao' => 'Sistema de gestão da clínica: agenda, pessoas atendidas, prontuário, contratos, termos e financeiro.', 'sistema' => true, 'subsistema' => false, 'servico' => false, 'liga_em' => [], 'pede_administrador' => true],
        ['codigo' => 'conectus', 'nome' => 'Conectus', 'descricao' => 'Atendimento e marketing pelo WhatsApp: conversas, secretária virtual com IA, campanhas e aniversários. Funciona sozinho ou ligado a outro sistema.', 'sistema' => true, 'subsistema' => true, 'servico' => false, 'liga_em' => ['encorpus'], 'pede_administrador' => false],
        ['codigo' => 'suporte', 'nome' => 'Suporte', 'descricao' => 'Chamados dos clientes à MarkCel, abertos de dentro dos sistemas e respondidos pela equipe da MarkCel.', 'sistema' => false, 'subsistema' => false, 'servico' => true, 'liga_em' => [], 'pede_administrador' => false],
        ['codigo' => 'enfeites', 'nome' => 'Enfeites', 'descricao' => 'Enfeites de datas especiais (moldura, peças e confete) que aparecem nas telas dos sistemas.', 'sistema' => false, 'subsistema' => false, 'servico' => true, 'liga_em' => [], 'pede_administrador' => false],
    ],

    'modulos' => [
        'conectus' => [
            ['chave' => 'catalogo', 'nome' => 'Catálogo de produtos', 'descricao' => 'Envio de produtos na conversa, ofertas nas campanhas e as consultas de produto da secretária virtual.'],
            ['chave' => 'vendas_do_erp', 'nome' => 'Vendas do ERP', 'descricao' => 'Filtros de compra, compradores e receita, "só quem comprou" e o pós-venda.'],
            ['chave' => 'clientes_vip', 'nome' => 'Clientes VIP', 'descricao' => 'A classificação dos clientes pela situação de compra.'],
            ['chave' => 'metas_e_comissao', 'nome' => 'Metas e comissão', 'descricao' => 'Metas de venda e comissão da equipe.'],
            ['chave' => 'cupons', 'nome' => 'Cupons', 'descricao' => 'Brinde e desconto no aniversário e a baixa do cupom. Desligado, o aniversário é só felicitação.'],
            ['chave' => 'perguntas_de_fechamento', 'nome' => 'Perguntas de fechamento do aniversário', 'descricao' => 'As perguntas que fecham a conversa do aniversário.'],
        ],
    ],
];
