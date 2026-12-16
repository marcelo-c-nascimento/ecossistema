<?php

/*
 * Carga inicial do Ecossistema da MarkCel: sistemas, itens configuráveis por sistema e os
 * tipos de empresa com os valores de hoje (com as áreas de atuação do tipo Clínica).
 *
 * Levantado só por leitura do código em 16/12/2026:
 * - Conectus  /home/marcelonascimento/Projetos/conectus  (HEAD 9280558)
 * - Encorpus  /home/marcelonascimento/Projetos/encorpus  (HEAD 45db118)
 *
 * Convenções desta carga:
 * - O "padrao" de cada item é neutro. Quando o código não tem texto neutro, o padrão é vazio
 *   ('' ou []): quem não tem valor no tipo fica sem o texto (o sistema usa a reserva dele).
 * - Os valores dos tipos são os textos de hoje, copiados como estão. Onde o código monta o texto
 *   com uma variável, ela virou marcador: {negocio} e {cliente} (termos do perfil) e
 *   {texto_da_data} (a frase da data sazonal). A constante Robo::FERRAMENTA_DE_REPASSE foi
 *   expandida para o valor dela, "repassar_para_atendente".
 * - Os plurais de "negócio" (lojas, clínicas, casas, negócios) não existem no código: foram
 *   escritos para caber na espécie "termo".
 * - O Encorpus só atende clínicas: só o tipo Clínica tem valores do Encorpus.
 * - Cada item traz, num comentário, a origem no código (C = Conectus, E = Encorpus).
 */

return [
    'sistemas' => [
        ['codigo' => 'encorpus', 'nome' => 'Encorpus', 'descricao' => 'Sistema de gestão da clínica: agenda, pessoas atendidas, prontuário, contratos, termos e financeiro.', 'sistema' => true, 'subsistema' => false, 'servico' => false, 'liga_em' => []],
        ['codigo' => 'conectus', 'nome' => 'Conectus', 'descricao' => 'Atendimento e marketing pelo WhatsApp: conversas, secretária virtual com IA, campanhas e aniversários. Funciona sozinho ou ligado a outro sistema.', 'sistema' => true, 'subsistema' => true, 'servico' => false, 'liga_em' => ['encorpus']],
        ['codigo' => 'suporte', 'nome' => 'Suporte', 'descricao' => 'Chamados dos clientes à MarkCel, abertos de dentro dos sistemas e respondidos pela equipe da MarkCel.', 'sistema' => false, 'subsistema' => false, 'servico' => true, 'liga_em' => ['encorpus', 'conectus']],
        // Hoje o enfeite só aparece no Encorpus (E resources/views/app.blade.php:46-50). O Conectus serve
        // o script, mas não o mostra nas telas dele (C resources/js/layouts/EmbutidoLayout.vue:13, "sem moldura").
        ['codigo' => 'enfeites', 'nome' => 'Enfeites', 'descricao' => 'Enfeites de datas especiais (moldura, peças e confete) que aparecem nas telas dos sistemas.', 'sistema' => false, 'subsistema' => false, 'servico' => true, 'liga_em' => ['encorpus']],
    ],

    'itens' => [
        'conectus' => [
            // ---------------------------------------------------------------- Vocabulário
            // C app/Enums/PerfilDoSistema.php:74-82 (cliente, clientes); C resources/js/lib/perfil.ts:10-16
            ['chave' => 'termo_cliente', 'rotulo' => 'Como chamar quem é atendido', 'grupo' => 'Vocabulário', 'especie' => 'termo', 'padrao' => ['singular' => 'cliente', 'plural' => 'clientes'], 'ajuda' => 'Aparece nas telas de Conversas, Contatos, Campanhas, Aniversário e Indicadores, e nas instruções da IA.', 'empresa_ajusta' => true],
            // C app/Enums/PerfilDoSistema.php:74-82 (negocio; só singular no código)
            ['chave' => 'termo_negocio', 'rotulo' => 'Como chamar o negócio', 'grupo' => 'Vocabulário', 'especie' => 'termo', 'padrao' => ['singular' => 'empresa', 'plural' => 'empresas'], 'ajuda' => 'O lugar que atende ("a loja", "a clínica"). Usado em frases da secretária virtual e da IA. Hoje o código só usa o singular.', 'empresa_ajusta' => true],
            // C app/Enums/PerfilDoSistema.php:74-82 (positivo, positivos)
            ['chave' => 'termo_positivo', 'rotulo' => 'Como chamar o atendimento que deu certo', 'grupo' => 'Vocabulário', 'especie' => 'termo', 'padrao' => ['singular' => 'resultado positivo', 'plural' => 'resultados positivos'], 'ajuda' => 'O resultado que conta nos Indicadores ("venda", "resultado positivo").', 'empresa_ajusta' => true],
            // C app/Enums/PerfilDoSistema.php:127-131
            ['chave' => 'nome_do_positivo_nos_indicadores', 'rotulo' => 'Título dos resultados positivos nos Indicadores', 'grupo' => 'Vocabulário', 'especie' => 'texto', 'padrao' => 'Resultados positivos', 'ajuda' => 'Título da coluna e do total dos encerramentos positivos em Indicadores.', 'empresa_ajusta' => true],
            // C app/Support/Indicadores/IndicadoresDeAtendimento.php:118
            ['chave' => 'rotulo_do_funil_positivo', 'rotulo' => 'Última etapa do funil dos Indicadores', 'grupo' => 'Vocabulário', 'especie' => 'texto', 'padrao' => 'Com resultado positivo', 'ajuda' => 'Nome da etapa do funil com os atendimentos encerrados como positivos.', 'empresa_ajusta' => true],
            // C app/Enums/StatusDaConversa.php:26
            ['chave' => 'rotulo_do_status_recusado', 'rotulo' => 'Nome do atendimento encerrado sem resultado positivo', 'grupo' => 'Vocabulário', 'especie' => 'texto', 'padrao' => 'Encerrado', 'ajuda' => 'Como o status "recusado" aparece nas telas de atendimento ("Recusado" na loja, "Encerrado" nos outros).', 'empresa_ajusta' => true],
            // C resources/js/pages/embutido/Robo.vue:48; secretaria/JeitoDeAtender.vue:59; secretaria/ConsultasEAcoes.vue:72 (critério: ehLoja)
            ['chave' => 'nome_da_assistente_nas_telas', 'rotulo' => 'Nome da assistente de IA nos títulos das telas', 'grupo' => 'Vocabulário', 'especie' => 'texto', 'padrao' => 'Atendente virtual', 'ajuda' => 'Sobretítulo das telas da secretária e do robô ("Atendente virtual" ou "Secretária virtual").', 'empresa_ajusta' => true],
            // C resources/js/pages/embutido/secretaria/JeitoDeAtender.vue:36; secretaria/ConsultasEAcoes.vue:41 (critério: ehLoja)
            ['chave' => 'palavra_da_assistente_nas_frases', 'rotulo' => 'Palavra para a assistente no meio das frases', 'grupo' => 'Vocabulário', 'especie' => 'texto', 'padrao' => 'atendente', 'ajuda' => 'Usada em textos de ajuda das telas da secretária ("o que a atendente faz").', 'empresa_ajusta' => true],
            // C app/Support/Atendimento/ParaTela.php:174 (critério: deCuidado; diverge da tela no tipo autônomo)
            ['chave' => 'rotulo_da_assistente_no_balao', 'rotulo' => 'Nome da assistente no balão da mensagem', 'grupo' => 'Vocabulário', 'especie' => 'texto', 'padrao' => 'Atendente virtual', 'ajuda' => 'Aparece no balão das mensagens que a IA mandou, em Atendimento › Conversas.', 'empresa_ajusta' => true],

            // ---------------------------------------------------------------- Recursos
            // C app/Enums/PerfilDoSistema.php:84-97; C app/Enums/RecursoDoPerfil.php:11-23
            ['chave' => 'recurso_catalogo', 'rotulo' => 'Catálogo de produtos', 'grupo' => 'Recursos', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'Envio de produtos na conversa, ofertas nas campanhas e as ferramentas de produto da IA.', 'empresa_ajusta' => false],
            ['chave' => 'recurso_vendas', 'rotulo' => 'Vendas do ERP', 'grupo' => 'Recursos', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'Filtros de compra, compradores e receita, "só quem comprou", Meu Pulso e o pós-venda.', 'empresa_ajusta' => false],
            ['chave' => 'recurso_cupons', 'rotulo' => 'Cupons do aniversário', 'grupo' => 'Recursos', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'Brinde e desconto no aniversário e a baixa do cupom no caixa. Desligado, o aniversário é só felicitação.', 'empresa_ajusta' => false],
            ['chave' => 'recurso_vip', 'rotulo' => 'Clientes VIP', 'grupo' => 'Recursos', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'A classificação ouro, prata e situação de compra dos clientes.', 'empresa_ajusta' => false],
            ['chave' => 'recurso_metas', 'rotulo' => 'Metas e comissão', 'grupo' => 'Recursos', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'Metas de venda e comissão da equipe.', 'empresa_ajusta' => false],
            ['chave' => 'recurso_cadastro_proprio', 'rotulo' => 'Cadastro próprio de pessoas', 'grupo' => 'Recursos', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'O Conectus é dono do cadastro (novo contato, importação e formulário). Desligado, as pessoas vêm do sistema principal e ficam só para leitura.', 'empresa_ajusta' => false],

            // ---------------------------------------------------------------- Emergência e saúde
            // C app/Enums/PerfilDoSistema.php:99-103 (usado em Robo.php:239,323,705,1014; Assistente.php:56,59; SugestoesDeCampanha.php:273; Aniversarios.php:374,420; ParaTela.php:174; aniversario/Index.vue:59-61)
            ['chave' => 'de_cuidado', 'rotulo' => 'Atende pessoas em cuidado de saúde', 'grupo' => 'Emergência e saúde', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'Liga o roteiro de cuidado da IA, a detecção de emergência (SAMU), a regra de nunca dar orientação de saúde, as datas de saúde nas sugestões de campanha e tira a pergunta de venda do aniversário.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Assistente.php:31
            ['chave' => 'regra_de_cuidado', 'rotulo' => 'Regra de cuidado em todo texto da IA', 'grupo' => 'Emergência e saúde', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Vai em toda instrução da IA (secretária, sugestão de resposta, campanha, aniversário, Google) quando o tipo é de cuidado.', 'empresa_ajusta' => false],
            // C app/Support/Ia/SinaisDeEmergencia.php:20
            ['chave' => 'emergencia_resposta_automatica', 'rotulo' => 'Resposta automática a um sinal de emergência', 'grupo' => 'Emergência e saúde', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'O que a secretária manda, sem a IA, quando a mensagem tem dor no peito, falta de ar, desmaio etc.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:75 (usado no roteiro de cuidado, :1027)
            ['chave' => 'emergencia_instrucao_da_ia', 'rotulo' => 'Instrução da IA para sinais de emergência', 'grupo' => 'Emergência e saúde', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Diz à IA quais são os sinais de emergência e o que fazer (SAMU, CVV, repasse urgente).', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:73 (usado no roteiro de cuidado, :1028)
            ['chave' => 'instrucao_relato_de_dor', 'rotulo' => 'Instrução da IA para relato de dor', 'grupo' => 'Emergência e saúde', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Como a IA acolhe quem conta que está com dor, sem sinal de emergência.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:82 (regra (3) de REGRAS_ACIMA; hoje vale para todos os tipos, :976)
            ['chave' => 'regra_de_emergencia_geral', 'rotulo' => 'Regra de emergência acima de todas', 'grupo' => 'Emergência e saúde', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Regra (3) das que valem acima das instruções da empresa. Hoje vai para todos os tipos, inclusive loja.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:508 (todos os tipos)
            ['chave' => 'emergencia_aviso_ao_repassar_urgente', 'rotulo' => 'Aviso à pessoa ao passar uma urgência para a equipe', 'grupo' => 'Emergência e saúde', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Mandado quando a conversa vai para a equipe como urgente. Vazio: vale a mensagem de repasse comum.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:584 (todos os tipos)
            ['chave' => 'emergencia_aviso_fora_do_horario', 'rotulo' => 'Aviso de urgência fora do horário da equipe', 'grupo' => 'Emergência e saúde', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Acrescentado à oferta urgente quando a equipe está fora do horário.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:649 (todos os tipos)
            ['chave' => 'emergencia_resposta_ao_nao', 'rotulo' => 'Resposta quando a pessoa diz não à urgência', 'grupo' => 'Emergência e saúde', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Mandada quando a pessoa recusa a passagem urgente para a equipe.', 'empresa_ajusta' => false],

            // ---------------------------------------------------------------- Atendimento virtual
            // C app/Support/Configuracoes/Configuracoes.php:126 (hoje igual para todos os tipos)
            ['chave' => 'apresentacao_da_secretaria', 'rotulo' => 'Apresentação e aviso de privacidade', 'grupo' => 'Atendimento virtual', 'especie' => 'texto', 'padrao' => 'Olá! Eu sou a {nome}. Respondo com ajuda de inteligência artificial e posso passar você para a nossa equipe a qualquer momento: é só escrever ATENDENTE. Por favor, não mande dados de cartão por aqui.{link}', 'ajuda' => 'Primeira mensagem da secretária em cada atendimento. Marcadores: {nome}, {empresa}, {link}.', 'empresa_ajusta' => true],
            // C app/Support/Configuracoes/Configuracoes.php:131-135 (hoje igual para todos os tipos)
            ['chave' => 'assuntos_proibidos', 'rotulo' => 'Assuntos proibidos', 'grupo' => 'Atendimento virtual', 'especie' => 'lista', 'padrao' => ['política, religião, futebol e outros assuntos fora da empresa', 'dados de outras pessoas'], 'ajuda' => 'Assuntos que a secretária não trata (passa para a equipe ou desvia).', 'empresa_ajusta' => true],
            // C app/Support/Ia/Robo.php:1016-1017 (fora do cuidado) e :1024-1025 (cuidado)
            ['chave' => 'roteiro_da_secretaria', 'rotulo' => 'Roteiro da secretária (papel e jeito)', 'grupo' => 'Atendimento virtual', 'especie' => 'lista', 'padrao' => [], 'ajuda' => 'Instruções de papel que vão para a IA, uma por linha. Marcadores: {negocio}, {cliente}.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:1030 (cuidado, com as ações do sistema)
            ['chave' => 'roteiro_repasse_com_acoes', 'rotulo' => 'Quando passar à equipe (com marcação pelo sistema)', 'grupo' => 'Atendimento virtual', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Instrução da IA quando o sistema ligado deixa marcar, remarcar e cancelar. Marcador: {cliente}.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:1031 (cuidado, sem as ações do sistema)
            ['chave' => 'roteiro_repasse_sem_acoes', 'rotulo' => 'Quando passar à equipe (sem marcação pelo sistema)', 'grupo' => 'Atendimento virtual', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Instrução da IA quando a secretária não marca horários. Marcador: {cliente}.', 'empresa_ajusta' => false],
            // C app/Support/Ia/Robo.php:706 (fora do cuidado) e :711 (cuidado, sem sistema)
            ['chave' => 'o_que_posso_por_aqui', 'rotulo' => 'O que a secretária faz (sem sistema ligado)', 'grupo' => 'Atendimento virtual', 'especie' => 'texto', 'padrao' => 'Por aqui eu posso tirar as suas dúvidas sobre a {negocio}.', 'ajuda' => 'Frase dita depois que a pessoa responde NÃO à oferta da equipe. Marcador: {negocio}.', 'empresa_ajusta' => true],
            // C app/Support/Ia/Robo.php:706 (fora do cuidado) e :710 (cuidado, com sistema)
            ['chave' => 'o_que_posso_por_aqui_com_sistema', 'rotulo' => 'O que a secretária faz (com sistema ligado)', 'grupo' => 'Atendimento virtual', 'especie' => 'texto', 'padrao' => 'Por aqui eu posso tirar as suas dúvidas sobre a {negocio}.', 'ajuda' => 'A mesma frase, quando há um sistema ligado em uso.', 'empresa_ajusta' => true],

            // ---------------------------------------------------------------- Mensagens automáticas
            // C app/Support/Configuracoes/Configuracoes.php:33-35 (geral) e PerfilDoSistema.php:118 (cuidado)
            ['chave' => 'palavras_de_saida', 'rotulo' => 'Palavras que tiram a pessoa do marketing', 'grupo' => 'Mensagens automáticas', 'especie' => 'lista', 'padrao' => ['sair', 'parar', 'pare', 'stop', 'cancelar', 'descadastrar', 'nao quero mais receber', 'nao quero receber'], 'ajuda' => 'Respostas que param as campanhas e o aniversário. Sem acento.', 'empresa_ajusta' => true],
            // C app/Support/Configuracoes/Configuracoes.php:37 (geral) e PerfilDoSistema.php:119 (cuidado)
            ['chave' => 'confirmacao_de_saida', 'rotulo' => 'Confirmação de saída do marketing', 'grupo' => 'Mensagens automáticas', 'especie' => 'texto', 'padrao' => 'Pronto! Você não vai mais receber nossas mensagens de ofertas e novidades. Se mudar de ideia, é só responder VOLTAR.', 'ajuda' => 'Mandada quando a pessoa pede para sair.', 'empresa_ajusta' => true],
            // C app/Support/Configuracoes/Configuracoes.php:38 (geral) e PerfilDoSistema.php:120 (cuidado; mesmo texto)
            ['chave' => 'confirmacao_de_volta', 'rotulo' => 'Confirmação de volta ao marketing', 'grupo' => 'Mensagens automáticas', 'especie' => 'texto', 'padrao' => 'Que bom ter você de volta! Você voltará a receber nossas novidades. Para parar, responda SAIR.', 'ajuda' => 'Mandada quando a pessoa responde VOLTAR.', 'empresa_ajusta' => true],
            // C app/Support/Configuracoes/Configuracoes.php:77 (geral) e PerfilDoSistema.php:121 (cuidado)
            ['chave' => 'rodape_das_campanhas', 'rotulo' => 'Rodapé das campanhas', 'grupo' => 'Mensagens automáticas', 'especie' => 'texto', 'padrao' => 'Para não receber mais nossas mensagens, responda SAIR.', 'ajuda' => 'Linha no fim de cada campanha. Vazio: sem rodapé.', 'empresa_ajusta' => true],

            // ---------------------------------------------------------------- Aniversário
            // C app/Support/Massa/VariacoesDoAniversario.php:33-36 (iguais para todos os tipos)
            ['chave' => 'aniversario_variacoes_felicitacao', 'rotulo' => 'Variações da felicitação', 'grupo' => 'Aniversário', 'especie' => 'lista', 'padrao' => ['Feliz aniversário, {nome}! 🎉 Toda a equipe da {unidade} deseja um dia muito especial para você.', 'Parabéns, {nome}! 🥳 Que o seu novo ano seja cheio de alegrias. Um abraço da equipe da {unidade}.'], 'ajuda' => 'Textos numerados que a empresa nova recebe; o envio sorteia um sem repetir no dia. Marcadores: {nome}, {unidade}.', 'empresa_ajusta' => true],
            // C app/Support/Massa/VariacoesDoAniversario.php:37-40
            ['chave' => 'aniversario_variacoes_brinde', 'rotulo' => 'Variações do brinde', 'grupo' => 'Aniversário', 'especie' => 'lista', 'padrao' => ['Feliz aniversário, {nome}! 🎁 Para comemorar o seu dia, a equipe da {unidade} preparou um brinde especial para você. É só apresentar o código {codigo_brinde} até {validade_brinde}.', 'Parabéns, {nome}! 🎉 Seu presente de aniversário está esperando por você na {unidade}. Mostre o código {codigo_brinde} até {validade_brinde}.'], 'ajuda' => 'Só com o recurso Cupons. Marcadores: {nome}, {unidade}, {codigo_brinde}, {validade_brinde}.', 'empresa_ajusta' => true],
            // C app/Support/Massa/VariacoesDoAniversario.php:41-43
            ['chave' => 'aniversario_variacoes_desconto', 'rotulo' => 'Variações do desconto', 'grupo' => 'Aniversário', 'especie' => 'lista', 'padrao' => ['Feliz aniversário, {nome}! 🎉 Para comemorar, você ganhou {desconto}% de desconto com o cupom {codigo_desconto}, válido até {validade_desconto}.'], 'ajuda' => 'Só com o recurso Cupons. Marcadores: {nome}, {desconto}, {codigo_desconto}, {validade_desconto}.', 'empresa_ajusta' => true],
            // C app/Support/Configuracoes/Configuracoes.php:85 (igual para todos os tipos)
            ['chave' => 'aniversario_texto_desconto_adicional', 'rotulo' => 'Texto do desconto no modo brinde e desconto', 'grupo' => 'Aniversário', 'especie' => 'texto', 'padrao' => 'Ou, se preferir, {desconto}% de desconto numa compra com o cupom {codigo_desconto}, válido até {validade_desconto}.', 'ajuda' => 'Vai depois do texto do brinde quando a pessoa pode escolher um dos dois.', 'empresa_ajusta' => true],
            // C app/Support/Configuracoes/Configuracoes.php:86-89 (geral) e PerfilDoSistema.php:123 (cuidado: vazio); Aniversarios.php:374
            ['chave' => 'aniversario_perguntas_de_fechamento', 'rotulo' => 'Perguntas de fechamento do aniversário', 'grupo' => 'Aniversário', 'especie' => 'lista', 'padrao' => [], 'ajuda' => 'Uma é sorteada e vai no fim da mensagem. Vazia: a mensagem termina sem pergunta.', 'empresa_ajusta' => true],

            // ---------------------------------------------------------------- Resultados do atendimento
            // C app/Enums/PerfilDoSistema.php:36-66 (positivo => true)
            ['chave' => 'resultados_positivos', 'rotulo' => 'Resultados que contam como positivos', 'grupo' => 'Resultados do atendimento', 'especie' => 'lista', 'padrao' => [], 'ajuda' => 'Opções de encerramento que contam nos Indicadores como positivas. A lista da empresa nasce daqui.', 'empresa_ajusta' => true],
            // C app/Enums/PerfilDoSistema.php:36-66 (positivo => false)
            ['chave' => 'resultados_outros', 'rotulo' => 'Outros resultados do encerramento', 'grupo' => 'Resultados do atendimento', 'especie' => 'lista', 'padrao' => ['Outro assunto'], 'ajuda' => 'Opções de encerramento que não contam como positivas.', 'empresa_ajusta' => true],

            // ---------------------------------------------------------------- Sugestões de campanha
            // C app/Support/Ia/SugestoesDeCampanha.php:35-48 (varejo) e :51-64 (saúde)
            ['chave' => 'campanhas_datas_sazonais', 'rotulo' => 'Datas do mês para sugerir campanha', 'grupo' => 'Sugestões de campanha', 'especie' => 'lista', 'padrao' => [], 'ajuda' => 'Doze linhas, de janeiro a dezembro, no formato "Nome da data | frase". Vazia: sem sugestão sazonal.', 'empresa_ajusta' => false],
            // C app/Support/Ia/SugestoesDeCampanha.php:238-239
            ['chave' => 'campanhas_texto_sazonal', 'rotulo' => 'Texto da sugestão sazonal', 'grupo' => 'Sugestões de campanha', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Molde da mensagem da data do mês. Marcadores: {nome}, {texto_da_data}.', 'empresa_ajusta' => false],
            // C app/Support/Ia/SugestoesDeCampanha.php:159-160
            ['chave' => 'campanhas_texto_aniversariantes', 'rotulo' => 'Texto da sugestão aos aniversariantes do mês', 'grupo' => 'Sugestões de campanha', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Mensagem sugerida para quem faz aniversário no mês. Marcador: {nome}.', 'empresa_ajusta' => false],
            // C app/Support/Ia/SugestoesDeCampanha.php:208
            ['chave' => 'campanhas_titulo_reativacao', 'rotulo' => 'Título da sugestão de retomar contato', 'grupo' => 'Sugestões de campanha', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Título da campanha para quem não conversa há mais de 90 dias.', 'empresa_ajusta' => false],
            // C app/Support/Ia/SugestoesDeCampanha.php:210-211
            ['chave' => 'campanhas_texto_reativacao', 'rotulo' => 'Texto da sugestão de retomar contato', 'grupo' => 'Sugestões de campanha', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Mensagem da campanha para quem não conversa há mais de 90 dias. Marcador: {nome}.', 'empresa_ajusta' => false],
        ],

        'encorpus' => [
            // ---------------------------------------------------------------- Vocabulário
            // E app/Support/Vocabulario.php:21 (NEUTRO) e :24 (DE_ALUNO); por área em Especialidade (atendido, atendidos)
            ['chave' => 'termo_atendido', 'rotulo' => 'Como chamar quem é atendido', 'grupo' => 'Vocabulário', 'especie' => 'termo', 'padrao' => ['singular' => 'Cliente', 'plural' => 'Clientes'], 'ajuda' => 'Nas telas, na agenda e nos textos da secretária. Cada área de atuação pode ter o seu.', 'empresa_ajusta' => true],
            // E app/Support/Vocabulario.php:21 e :24 (sessao, sessoes)
            ['chave' => 'termo_sessao', 'rotulo' => 'Como chamar cada atendimento marcado', 'grupo' => 'Vocabulário', 'especie' => 'termo', 'padrao' => ['singular' => 'atendimento', 'plural' => 'atendimentos'], 'ajuda' => 'Sessão, aula ou consulta: na agenda, nos contratos e nos avisos.', 'empresa_ajusta' => true],
            // E app/Support/Vocabulario.php:21 e :24 (grupo, grupos)
            ['chave' => 'termo_grupo', 'rotulo' => 'Como chamar o atendimento em grupo', 'grupo' => 'Vocabulário', 'especie' => 'termo', 'padrao' => ['singular' => 'grupo', 'plural' => 'grupos'], 'ajuda' => 'Grupo ou turma: no quadro de turmas da agenda e nos contratos.', 'empresa_ajusta' => true],
            // E app/Models/Clinica.php:142-144 (EQUIPAMENTO_PADRAO, EQUIPAMENTOS_PADRAO)
            ['chave' => 'termo_equipamento', 'rotulo' => 'Como chamar os equipamentos', 'grupo' => 'Vocabulário', 'especie' => 'termo', 'padrao' => ['singular' => 'Equipamento', 'plural' => 'Equipamentos'], 'ajuda' => 'Nome do módulo de equipamentos (ex.: Aparelho). A clínica muda em Configurações › Clínica › Marca.', 'empresa_ajusta' => true],

            // ---------------------------------------------------------------- Partida da clínica
            // E app/Support/PacotesDePartida.php:24-28 e :69-75; E config/encorpus.php:65
            ['chave' => 'pacote_de_partida', 'rotulo' => 'Pacote de partida', 'grupo' => 'Partida da clínica', 'especie' => 'texto', 'padrao' => 'em-branco', 'ajuda' => 'O que os seeders criam numa clínica nova: fisioterapia-e-pilates, multiprofissional ou em-branco.', 'empresa_ajusta' => false],
            // E app/Support/PacotesDePartida.php:30,32,49 (termos de cada pacote; o recibo entra sempre, :97)
            ['chave' => 'termos_de_partida', 'rotulo' => 'Termos criados na partida', 'grupo' => 'Partida da clínica', 'especie' => 'lista', 'padrao' => ['aviso-de-privacidade', 'consentimento-do-responsavel'], 'ajuda' => 'Chaves dos termos que a clínica nova recebe como rascunho (o recibo do Financeiro entra sempre).', 'empresa_ajusta' => false],
            // E app/Support/PacotesDePartida.php:37 (MODELOS_DE_CONTRATO); E app/Models/Contrato.php:189-202
            ['chave' => 'contratos_de_partida', 'rotulo' => 'Modelos de contrato criados na partida', 'grupo' => 'Partida da clínica', 'especie' => 'lista', 'padrao' => [], 'ajuda' => 'Chaves dos modelos de contrato que a clínica nova recebe como rascunho.', 'empresa_ajusta' => false],
            // E app/Support/PacotesDePartida.php:35 (MODELOS_DE_DOCUMENTO)
            ['chave' => 'documentos_de_partida', 'rotulo' => 'Documentos criados na partida', 'grupo' => 'Partida da clínica', 'especie' => 'lista', 'padrao' => [], 'ajuda' => 'Chaves dos documentos da Central de documentos (declarações, atestado, relatório...).', 'empresa_ajusta' => false],
            // E app/Support/PacotesDePartida.php:50,57,64; E database/seeders/ModelosIniciaisSeeder.php:61,104-106
            ['chave' => 'tcle_de_partida', 'rotulo' => 'Texto do consentimento informado (TCLE)', 'grupo' => 'Partida da clínica', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Arquivo do TCLE de partida: consentimento-informado (fisioterapia), consentimento-informado-generico ou vazio (sem TCLE).', 'empresa_ajusta' => false],

            // ---------------------------------------------------------------- Secretária virtual
            // E app/Support/Conectus/Secretaria/PublicoDaSecretaria.php:8-20
            ['chave' => 'publicos_da_secretaria', 'rotulo' => 'Quem a secretária atende', 'grupo' => 'Secretária virtual', 'especie' => 'lista', 'padrao' => [], 'ajuda' => 'Rótulos dos públicos do catálogo, na ordem das chaves nao_cadastrado, paciente, responsavel, equipe.', 'empresa_ajusta' => false],
            // E app/Models/ConfiguracaoDaSecretaria.php:52-57
            ['chave' => 'campos_das_orientacoes', 'rotulo' => 'Campos das Orientações por área', 'grupo' => 'Secretária virtual', 'especie' => 'lista', 'padrao' => ['O que levar', 'Como é o primeiro atendimento', 'Outras orientações'], 'ajuda' => 'Os campos de cada bloco em Secretária virtual › Orientações (chaves o_que_levar, roupa, primeiro_atendimento, outras).', 'empresa_ajusta' => false],
            // E app/Support/Conectus/Secretaria/FontesDaSecretaria.php:68-74
            ['chave' => 'secretaria_nunca_informa', 'rotulo' => 'O que a secretária nunca informa', 'grupo' => 'Secretária virtual', 'especie' => 'lista', 'padrao' => ['dados de outra pessoa'], 'ajuda' => 'Vai nas instruções do catálogo e na tela "O que a secretária sabe".', 'empresa_ajusta' => false],

            // ---------------------------------------------------------------- Área de atuação (valores sobrepostos pelas áreas)
            // E database/seeders/EspecialidadesSeeder.php:30,42,55,67 (nome_curto)
            ['chave' => 'nome_curto_da_area', 'rotulo' => 'Nome curto da área', 'grupo' => 'Área de atuação', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Nome abreviado da área na agenda e nas etiquetas.', 'empresa_ajusta' => true],
            // E database/seeders/EspecialidadesSeeder.php:34,47,59,71 (papel_padrao); E app/Enums/TipoDePapel.php:11-12
            ['chave' => 'papel_padrao_da_area', 'rotulo' => 'Papel de quem é atendido na área', 'grupo' => 'Área de atuação', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'A chave do papel com que a pessoa entra na área (hoje o Encorpus conhece paciente e aluno) e o vocabulário de partida dela.', 'empresa_ajusta' => true],
            // E database/seeders/EspecialidadesSeeder.php:33,46,58,70 (acesso_restrito)
            ['chave' => 'acesso_restrito', 'rotulo' => 'Área de acesso restrito', 'grupo' => 'Área de atuação', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'Só quem atende a área vê os dados dela; a secretária não oferece a área.', 'empresa_ajusta' => true],
            // E database/seeders/EspecialidadesSeeder.php:37,50,62,74 (usa_turmas)
            ['chave' => 'usa_turmas', 'rotulo' => 'Trabalha com turmas', 'grupo' => 'Área de atuação', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'Liga o quadro de turmas e os horários em grupo da área.', 'empresa_ajusta' => true],
            // E database/seeders/EspecialidadesSeeder.php:38,51,63,76 (falta_conta_como_sessao)
            ['chave' => 'falta_conta_como_sessao', 'rotulo' => 'Falta conta como atendimento feito', 'grupo' => 'Área de atuação', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'A falta e o cancelamento tardio gastam o atendimento do plano.', 'empresa_ajusta' => true],
            // E app/Support/Prontuario/BibliotecaDeFichas.php:20-25,41-44; E ModelosIniciaisDeFicha.php:35-85
            ['chave' => 'ficha_de_avaliacao_de_partida', 'rotulo' => 'Ficha de avaliação de partida', 'grupo' => 'Área de atuação', 'especie' => 'texto', 'padrao' => '', 'ajuda' => 'Chave do modelo da biblioteca de fichas (fisioterapia, pilates, osteopatia, fisioterapia-pelvica, nutricao, fonoaudiologia, psicologia, educacao-fisica). Vazio: sem ficha de partida.', 'empresa_ajusta' => true],
            // E app/Support/Prontuario/ModelosIniciaisDeFicha.php:17 (padrão) e :25-30 (por área)
            ['chave' => 'obrigatorios_da_evolucao', 'rotulo' => 'Campos obrigatórios para finalizar a evolução', 'grupo' => 'Área de atuação', 'especie' => 'lista', 'padrao' => ['texto'], 'ajuda' => 'Chaves dos campos da evolução que precisam estar preenchidos.', 'empresa_ajusta' => true],
            // E app/Support/Prontuario/ModelosIniciaisDeFicha.php:105; padrão da coluna em E database/migrations/2026_11_04_130909_create_prontuario_tables.php:38
            ['chave' => 'registro_por_aula', 'rotulo' => 'Registro por aula no prontuário', 'grupo' => 'Área de atuação', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'O prontuário pede um registro curto por aula, em vez da evolução completa.', 'empresa_ajusta' => true],
            // E app/Support/Prontuario/ModelosIniciaisDeFicha.php:103 ('bloqueio'); padrão 'aviso' em E database/migrations/2026_11_04_130909_create_prontuario_tables.php:42
            ['chave' => 'bloqueia_avaliacao_sem_anuencia', 'rotulo' => 'Bloquear a avaliação sem o termo de anuência', 'grupo' => 'Área de atuação', 'especie' => 'liga_desliga', 'padrao' => false, 'ajuda' => 'Ligado: a avaliação não começa sem o termo de anuência da área. Desligado: só avisa.', 'empresa_ajusta' => true],
            // E database/seeders/ContratosSeeder.php:36,45-48
            ['chave' => 'modalidades_de_contrato_de_partida', 'rotulo' => 'Modalidades de contrato de partida', 'grupo' => 'Área de atuação', 'especie' => 'lista', 'padrao' => [], 'ajuda' => 'Modalidades (com planos mensal, fidelidade e pacote) que a área recebe na partida.', 'empresa_ajusta' => false],
        ],

        'suporte' => [],
        'enfeites' => [],
    ],

    'tipos' => [
        // ==================================================================== Loja
        ['codigo' => 'loja', 'nome' => 'Loja', 'descricao' => 'Loja (varejo): vende produtos, com catálogo, vendas do ERP, cupons, VIP e metas.', 'valores' => [
            'conectus' => [
                'termo_cliente' => ['singular' => 'cliente', 'plural' => 'clientes'],
                'termo_negocio' => ['singular' => 'loja', 'plural' => 'lojas'],
                'termo_positivo' => ['singular' => 'venda', 'plural' => 'vendas'],
                'nome_do_positivo_nos_indicadores' => 'Vendas',
                'rotulo_do_funil_positivo' => 'Com venda',
                'rotulo_do_status_recusado' => 'Recusado',
                'nome_da_assistente_nas_telas' => 'Atendente virtual',
                'palavra_da_assistente_nas_frases' => 'atendente',
                'rotulo_da_assistente_no_balao' => 'Atendente virtual',
                'recurso_catalogo' => true,
                'recurso_vendas' => true,
                'recurso_cupons' => true,
                'recurso_vip' => true,
                'recurso_metas' => true,
                'recurso_cadastro_proprio' => true,
                'de_cuidado' => false,
                'regra_de_emergencia_geral' => 'Emergência: oriente o SAMU (192), pergunte se é uma emergência e, com o sim, use repassar_para_atendente com urgente: true, a qualquer hora.',
                'emergencia_aviso_ao_repassar_urgente' => 'Pronto: passei agora para a nossa equipe, como urgente. Se piorar ou se não houver resposta logo, não espere: ligue para o SAMU (192).',
                'emergencia_aviso_fora_do_horario' => 'Fora do horário de atendimento a equipe pode demorar a ver: se for grave, não espere a resposta e ligue para o 192.',
                'emergencia_resposta_ao_nao' => 'Tudo bem. Se mudar ou piorar, ligue para o SAMU (192) ou me avise por aqui. Posso ajudar em mais alguma coisa?',
                'apresentacao_da_secretaria' => 'Olá! Eu sou a {nome}. Respondo com ajuda de inteligência artificial e posso passar você para a nossa equipe a qualquer momento: é só escrever ATENDENTE. Por favor, não conte por aqui detalhes de saúde nem mande dados de cartão.{link}',
                'assuntos_proibidos' => ['diagnóstico, exames, remédios ou orientação de tratamento', 'política, religião, futebol e outros assuntos fora da empresa', 'dados de outras pessoas'],
                'roteiro_da_secretaria' => [
                    'Responda em mensagens curtas (até 3 frases para cada assunto perguntado). Não se apresente: a apresentação já foi enviada. Faça no máximo 2 perguntas antes de mostrar produtos.',
                    'Quando o cliente quiser fechar a compra ou pedir algo que você não pode resolver (troca, entrega, pagamento, reclamação), pergunte se ele quer que você passe a conversa para a equipe e use a ferramenta repassar_para_atendente com o sim dele; se ele mesmo pedir para falar com uma pessoa, use na hora.',
                ],
                'o_que_posso_por_aqui' => 'Por aqui eu posso tirar as suas dúvidas e mostrar os nossos produtos.',
                'o_que_posso_por_aqui_com_sistema' => 'Por aqui eu posso tirar as suas dúvidas e mostrar os nossos produtos.',
                'palavras_de_saida' => ['sair', 'parar', 'pare', 'stop', 'cancelar', 'descadastrar', 'nao quero mais receber', 'nao quero receber'],
                'confirmacao_de_saida' => 'Pronto! Você não vai mais receber nossas mensagens de ofertas e novidades. Se mudar de ideia, é só responder VOLTAR.',
                'confirmacao_de_volta' => 'Que bom ter você de volta! Você voltará a receber nossas novidades. Para parar, responda SAIR.',
                'rodape_das_campanhas' => 'Para não receber mais nossas mensagens, responda SAIR.',
                'aniversario_variacoes_felicitacao' => ['Feliz aniversário, {nome}! 🎉 Toda a equipe da {unidade} deseja um dia muito especial para você.', 'Parabéns, {nome}! 🥳 Que o seu novo ano seja cheio de alegrias. Um abraço da equipe da {unidade}.'],
                'aniversario_variacoes_brinde' => ['Feliz aniversário, {nome}! 🎁 Para comemorar o seu dia, a equipe da {unidade} preparou um brinde especial para você. É só apresentar o código {codigo_brinde} até {validade_brinde}.', 'Parabéns, {nome}! 🎉 Seu presente de aniversário está esperando por você na {unidade}. Mostre o código {codigo_brinde} até {validade_brinde}.'],
                'aniversario_variacoes_desconto' => ['Feliz aniversário, {nome}! 🎉 Para comemorar, você ganhou {desconto}% de desconto com o cupom {codigo_desconto}, válido até {validade_desconto}.'],
                'aniversario_texto_desconto_adicional' => 'Ou, se preferir, {desconto}% de desconto numa compra com o cupom {codigo_desconto}, válido até {validade_desconto}.',
                'aniversario_perguntas_de_fechamento' => ['Quer que a gente já deixe tudo separado para você?', 'Posso ajudar em mais alguma coisa?'],
                'resultados_positivos' => ['Venda pelo chat', 'Venda fora do chat'],
                'resultados_outros' => ['Sem venda'],
                'campanhas_datas_sazonais' => [
                    'Volta às aulas | Prepare a volta às aulas com a gente',
                    'Carnaval | Carnaval chegando: venha se preparar',
                    'Dia da Mulher | Uma homenagem para elas no Dia da Mulher',
                    'Páscoa | Novidades de Páscoa esperando por você',
                    'Dia das Mães | O presente perfeito para o Dia das Mães',
                    'Dia dos Namorados | Surpreenda no Dia dos Namorados',
                    'Férias de julho | Férias de julho: aproveite as novidades',
                    'Dia dos Pais | Presentes especiais para o Dia dos Pais',
                    'Dia do Cliente | Dia do Cliente: você merece um carinho',
                    'Dia das Crianças | Alegria garantida no Dia das Crianças',
                    'Black Friday | A Black Friday está chegando',
                    'Natal | Os presentes de Natal estão aqui',
                ],
                'campanhas_texto_sazonal' => 'Oi, {nome}! {texto_da_data}. Venha conferir ou peça por aqui mesmo!',
                'campanhas_texto_aniversariantes' => 'Oi, {nome}! Seu aniversário está chegando e preparamos um carinho especial para você. Passe aqui para conferir as novidades!',
                'campanhas_titulo_reativacao' => 'Saudade de você',
                'campanhas_texto_reativacao' => 'Oi, {nome}! Faz tempo que a gente não conversa e sentimos sua falta. Temos novidades que são a sua cara: quer conhecer?',
            ],
        ], 'areas' => []],

        // ==================================================================== Clínica
        ['codigo' => 'clinica', 'nome' => 'Clínica', 'descricao' => 'Clínica de saúde: atende pacientes, marca consultas e sessões; tom de cuidado, sem venda.', 'valores' => [
            'conectus' => [
                'termo_cliente' => ['singular' => 'paciente', 'plural' => 'pacientes'],
                'termo_negocio' => ['singular' => 'clínica', 'plural' => 'clínicas'],
                'termo_positivo' => ['singular' => 'resultado positivo', 'plural' => 'resultados positivos'],
                'nome_do_positivo_nos_indicadores' => 'Resultados positivos',
                'rotulo_do_funil_positivo' => 'Com resultado positivo',
                'rotulo_do_status_recusado' => 'Encerrado',
                'nome_da_assistente_nas_telas' => 'Secretária virtual',
                'palavra_da_assistente_nas_frases' => 'secretária',
                'rotulo_da_assistente_no_balao' => 'Secretária',
                'recurso_catalogo' => false,
                'recurso_vendas' => false,
                'recurso_cupons' => false,
                'recurso_vip' => false,
                'recurso_metas' => false,
                'recurso_cadastro_proprio' => false,
                'de_cuidado' => true,
                'regra_de_cuidado' => 'Nunca dê orientação clínica ou de saúde: nada de diagnóstico, do que um sintoma pode ser, remédios, exames, tratamento ou cuidados. Se perguntarem, diga com gentileza que isso é com o profissional e ofereça marcar um horário. Em urgência, oriente procurar atendimento de emergência (SAMU 192); se a pessoa falar em se machucar ou em suicídio, indique também o CVV (188, ligação gratuita, 24 horas).',
                'emergencia_resposta_automatica' => 'Se isso está acontecendo agora, ligue já para o SAMU (192) ou procure o pronto-socorro mais próximo. É uma emergência? Se for, responda *SIM* que eu passo agora para a nossa equipe, como urgente.',
                'emergencia_instrucao_da_ia' => 'Sinais de emergência (dor no peito, falta de ar, desmaio, sangramento forte, queda com suspeita de fratura, perda de força ou de fala) ou pensamento de se machucar: sem outras perguntas, oriente ligar já para o SAMU (192) ou procurar o pronto-socorro (e o CVV, 188, se falar em se machucar) e pergunte se é uma emergência, para você passar agora para a equipe. Com o sim, use repassar_para_atendente com urgente: true (vale a qualquer hora, também fora do horário da equipe).',
                'instrucao_relato_de_dor' => 'Quando a pessoa contar que está com dor ou mal-estar, sem sinal de emergência: acolha e faça uma ou duas perguntas curtas (onde dói e desde quando), uma de cada vez; não diga o que pode ser nem o que fazer. Depois, pergunte se ela quer que você passe a conversa para a equipe e use repassar_para_atendente só quando ela disser que sim, com as respostas dela no resumo.',
                'regra_de_emergencia_geral' => 'Emergência: oriente o SAMU (192), pergunte se é uma emergência e, com o sim, use repassar_para_atendente com urgente: true, a qualquer hora.',
                'emergencia_aviso_ao_repassar_urgente' => 'Pronto: passei agora para a nossa equipe, como urgente. Se piorar ou se não houver resposta logo, não espere: ligue para o SAMU (192).',
                'emergencia_aviso_fora_do_horario' => 'Fora do horário de atendimento a equipe pode demorar a ver: se for grave, não espere a resposta e ligue para o 192.',
                'emergencia_resposta_ao_nao' => 'Tudo bem. Se mudar ou piorar, ligue para o SAMU (192) ou me avise por aqui. Posso ajudar em mais alguma coisa?',
                'apresentacao_da_secretaria' => 'Olá! Eu sou a {nome}. Respondo com ajuda de inteligência artificial e posso passar você para a nossa equipe a qualquer momento: é só escrever ATENDENTE. Por favor, não conte por aqui detalhes de saúde nem mande dados de cartão.{link}',
                'assuntos_proibidos' => ['diagnóstico, exames, remédios ou orientação de tratamento', 'política, religião, futebol e outros assuntos fora da empresa', 'dados de outras pessoas'],
                'roteiro_da_secretaria' => [
                    'Responda em mensagens curtas (até 3 frases para cada assunto perguntado), com acolhimento. Não se apresente: a apresentação já foi enviada.',
                    'Seu papel: tirar dúvidas sobre a {negocio} (serviços, profissionais, horários, endereço, como funciona) usando só os dados do sistema e as perguntas frequentes, e levar a pessoa a marcar um horário.',
                ],
                'roteiro_repasse_com_acoes' => 'Marcar, remarcar e cancelar só pelas ferramentas do sistema. Para um pedido que elas não fazem (não para uma dúvida que você não sabe responder), quando o {cliente} quiser negociar valores ou pagamento (desconto, parcelamento), falar de débito, documentos ou de um atendimento já feito, ou reclamar: pergunte se ele quer que você passe a conversa para a equipe e use a ferramenta repassar_para_atendente com o sim. Valores e formas de pagamento, só os que o sistema devolver. Se ele mesmo pedir para falar com uma pessoa, use na hora.',
                'roteiro_repasse_sem_acoes' => 'Você não marca, remarca nem cancela horários. Quando o {cliente} quiser marcar, remarcar ou cancelar, negociar valores ou pagamento (desconto, parcelamento), falar de débito, documentos ou de um atendimento já feito, ou reclamar: pergunte se ele quer que você passe a conversa para a equipe e use a ferramenta repassar_para_atendente com o sim. Se ele mesmo pedir para falar com uma pessoa, use na hora.',
                'o_que_posso_por_aqui' => 'Por aqui eu posso tirar as suas dúvidas sobre a {negocio}.',
                'o_que_posso_por_aqui_com_sistema' => 'Por aqui eu posso ver os seus horários, marcar, remarcar ou cancelar e tirar as suas dúvidas.',
                'palavras_de_saida' => ['sair', 'parar', 'pare', 'stop', 'descadastrar', 'nao quero mais receber', 'nao quero receber'],
                'confirmacao_de_saida' => 'Pronto! Você não vai mais receber nossas mensagens de novidades. Os avisos dos seus atendimentos continuam normalmente. Se mudar de ideia, é só responder VOLTAR.',
                'confirmacao_de_volta' => 'Que bom ter você de volta! Você voltará a receber nossas novidades. Para parar, responda SAIR.',
                'rodape_das_campanhas' => 'Para não receber mais nossas novidades, responda SAIR.',
                'aniversario_variacoes_felicitacao' => ['Feliz aniversário, {nome}! 🎉 Toda a equipe da {unidade} deseja um dia muito especial para você.', 'Parabéns, {nome}! 🥳 Que o seu novo ano seja cheio de alegrias. Um abraço da equipe da {unidade}.'],
                'aniversario_variacoes_brinde' => ['Feliz aniversário, {nome}! 🎁 Para comemorar o seu dia, a equipe da {unidade} preparou um brinde especial para você. É só apresentar o código {codigo_brinde} até {validade_brinde}.', 'Parabéns, {nome}! 🎉 Seu presente de aniversário está esperando por você na {unidade}. Mostre o código {codigo_brinde} até {validade_brinde}.'],
                'aniversario_variacoes_desconto' => ['Feliz aniversário, {nome}! 🎉 Para comemorar, você ganhou {desconto}% de desconto com o cupom {codigo_desconto}, válido até {validade_desconto}.'],
                'aniversario_texto_desconto_adicional' => 'Ou, se preferir, {desconto}% de desconto numa compra com o cupom {codigo_desconto}, válido até {validade_desconto}.',
                'aniversario_perguntas_de_fechamento' => [],
                'resultados_positivos' => ['Marcou consulta', 'Fechamos pacote'],
                'resultados_outros' => ['Remarcou consulta', 'Cancelou consulta', 'Perguntou sobre pacotes', 'Outro assunto'],
                'campanhas_datas_sazonais' => [
                    'Janeiro Branco | Janeiro Branco é o mês de cuidar da saúde mental e emocional',
                    'Fevereiro Roxo | Fevereiro Roxo lembra a atenção ao lúpus, à fibromialgia e ao Alzheimer',
                    'Março Lilás | Março Lilás é o mês da prevenção do câncer do colo do útero',
                    'Dia Mundial da Saúde | Em abril tem o Dia Mundial da Saúde: um bom lembrete para cuidar de você',
                    'Dia das Mães | Neste Dia das Mães, um convite para cuidar de quem sempre cuida',
                    'Junho Vermelho | Junho Vermelho lembra que doar sangue salva vidas',
                    'Julho Amarelo | Julho Amarelo é o mês da prevenção das hepatites virais',
                    'Agosto Dourado | Agosto Dourado é o mês de incentivo ao aleitamento materno',
                    'Setembro Amarelo | Setembro Amarelo: falar sobre saúde emocional é um gesto de cuidado',
                    'Outubro Rosa | Outubro Rosa é o mês da prevenção do câncer de mama',
                    'Novembro Azul | Novembro Azul é o mês do cuidado com a saúde do homem',
                    'Dezembro Laranja | Dezembro Laranja lembra a proteção da pele contra o sol no verão',
                ],
                'campanhas_texto_sazonal' => 'Oi, {nome}! {texto_da_data}. Se quiser marcar um horário, é só responder por aqui.',
                'campanhas_texto_aniversariantes' => 'Oi, {nome}! Seu aniversário está chegando e toda a equipe já está torcendo por um novo ano com muita saúde. Conte com a gente!',
                'campanhas_titulo_reativacao' => 'Retomar os cuidados',
                'campanhas_texto_reativacao' => 'Oi, {nome}! Faz tempo que a gente não conversa. Que tal retomar os seus cuidados? Se quiser marcar um horário, é só responder por aqui.',
            ],
            'encorpus' => [
                'termo_atendido' => ['singular' => 'Paciente', 'plural' => 'Pacientes'],
                'termo_sessao' => ['singular' => 'sessão', 'plural' => 'sessões'],
                'termo_grupo' => ['singular' => 'grupo', 'plural' => 'grupos'],
                'termo_equipamento' => ['singular' => 'Equipamento', 'plural' => 'Equipamentos'],
                'pacote_de_partida' => 'fisioterapia-e-pilates',
                'termos_de_partida' => ['aviso-de-privacidade', 'consentimento-do-responsavel', 'consentimento-informado', 'uso-de-imagem', 'anuencia-avaliacao-pelvica'],
                'contratos_de_partida' => ['contrato-pilates', 'contrato-tratamento', 'contrato-pj-atendimento', 'contrato-pj-percentual', 'contrato-pj-periodo', 'termo-de-marca'],
                'documentos_de_partida' => ['documento-comparecimento', 'documento-acompanhante', 'documento-frequencia', 'documento-reembolso', 'documento-atestado', 'documento-relatorio', 'documento-aptidao', 'documento-alta', 'documento-pagamentos-anual', 'documento-encaminhamento'],
                'tcle_de_partida' => 'consentimento-informado',
                'publicos_da_secretaria' => ['Não cadastrado', 'Paciente ou aluno', 'Responsável legal', 'Equipe'],
                'campos_das_orientacoes' => ['O que levar', 'Roupa', 'Como é o primeiro atendimento', 'Outras orientações'],
                'secretaria_nunca_informa' => [
                    'prontuário, diagnóstico, evolução e qualquer registro clínico',
                    'orientação clínica (remédio, exercício, se pode ou não fazer algo)',
                    'débito, saldo, guia e o financeiro da pessoa',
                    'dados de outra pessoa',
                    'valor a quem vai pelo convênio',
                ],
            ],
        ], 'areas' => [
            // E database/seeders/EspecialidadesSeeder.php:28-39
            ['nome' => 'Fisioterapia', 'descricao' => 'Ortopedia, pós-cirúrgico, esportiva e reabilitação geral', 'valores' => ['encorpus' => [
                'nome_curto_da_area' => 'Fisio',
                'papel_padrao_da_area' => 'paciente',
                'ficha_de_avaliacao_de_partida' => 'fisioterapia',
                'obrigatorios_da_evolucao' => ['dor_antes', 'condutas', 'texto'],
            ]]],
            // E database/seeders/EspecialidadesSeeder.php:40-52
            ['nome' => 'Fisioterapia Pélvica', 'descricao' => 'Assoalho pélvico, gestação, puerpério e uroginecologia', 'valores' => ['encorpus' => [
                'nome_curto_da_area' => 'Pélvica',
                'papel_padrao_da_area' => 'paciente',
                'acesso_restrito' => true,
                'ficha_de_avaliacao_de_partida' => 'fisioterapia-pelvica',
                'obrigatorios_da_evolucao' => ['dor_antes', 'condutas', 'texto'],
                'bloqueia_avaliacao_sem_anuencia' => true,
            ]]],
            // E database/seeders/EspecialidadesSeeder.php:53-64
            ['nome' => 'Osteopatia', 'descricao' => 'Terapia manual, dor crônica e disfunções viscerais', 'valores' => ['encorpus' => [
                'nome_curto_da_area' => 'Osteopatia',
                'papel_padrao_da_area' => 'paciente',
                'ficha_de_avaliacao_de_partida' => 'osteopatia',
                'obrigatorios_da_evolucao' => ['dor_antes', 'condutas', 'texto'],
            ]]],
            // E database/seeders/EspecialidadesSeeder.php:65-77; vocabulário DE_ALUNO em E app/Support/Vocabulario.php:24
            ['nome' => 'Pilates', 'descricao' => 'Aulas em grupo e atendimento individual no studio', 'valores' => ['encorpus' => [
                'termo_atendido' => ['singular' => 'Aluno(a)', 'plural' => 'Alunos'],
                'termo_sessao' => ['singular' => 'aula', 'plural' => 'aulas'],
                'termo_grupo' => ['singular' => 'turma', 'plural' => 'turmas'],
                'nome_curto_da_area' => 'Pilates',
                'papel_padrao_da_area' => 'aluno',
                'usa_turmas' => true,
                'falta_conta_como_sessao' => true,
                'ficha_de_avaliacao_de_partida' => 'pilates',
                'obrigatorios_da_evolucao' => ['texto'],
                'registro_por_aula' => true,
                'modalidades_de_contrato_de_partida' => ['Turma de até 3', 'Dupla', 'Individual'],
            ]]],
        ]],

        // ==================================================================== ILPI
        ['codigo' => 'ilpi', 'nome' => 'ILPI', 'descricao' => 'ILPI (instituição de longa permanência para idosos): fala com familiares de residentes; tom de cuidado, sem venda.', 'valores' => [
            'conectus' => [
                'termo_cliente' => ['singular' => 'familiar', 'plural' => 'familiares'],
                'termo_negocio' => ['singular' => 'casa', 'plural' => 'casas'],
                'termo_positivo' => ['singular' => 'resultado positivo', 'plural' => 'resultados positivos'],
                'nome_do_positivo_nos_indicadores' => 'Resultados positivos',
                'rotulo_do_funil_positivo' => 'Com resultado positivo',
                'rotulo_do_status_recusado' => 'Encerrado',
                'nome_da_assistente_nas_telas' => 'Secretária virtual',
                'palavra_da_assistente_nas_frases' => 'secretária',
                'rotulo_da_assistente_no_balao' => 'Secretária',
                'recurso_catalogo' => false,
                'recurso_vendas' => false,
                'recurso_cupons' => false,
                'recurso_vip' => false,
                'recurso_metas' => false,
                'recurso_cadastro_proprio' => false,
                'de_cuidado' => true,
                'regra_de_cuidado' => 'Nunca dê orientação clínica ou de saúde: nada de diagnóstico, do que um sintoma pode ser, remédios, exames, tratamento ou cuidados. Se perguntarem, diga com gentileza que isso é com o profissional e ofereça marcar um horário. Em urgência, oriente procurar atendimento de emergência (SAMU 192); se a pessoa falar em se machucar ou em suicídio, indique também o CVV (188, ligação gratuita, 24 horas).',
                'emergencia_resposta_automatica' => 'Se isso está acontecendo agora, ligue já para o SAMU (192) ou procure o pronto-socorro mais próximo. É uma emergência? Se for, responda *SIM* que eu passo agora para a nossa equipe, como urgente.',
                'emergencia_instrucao_da_ia' => 'Sinais de emergência (dor no peito, falta de ar, desmaio, sangramento forte, queda com suspeita de fratura, perda de força ou de fala) ou pensamento de se machucar: sem outras perguntas, oriente ligar já para o SAMU (192) ou procurar o pronto-socorro (e o CVV, 188, se falar em se machucar) e pergunte se é uma emergência, para você passar agora para a equipe. Com o sim, use repassar_para_atendente com urgente: true (vale a qualquer hora, também fora do horário da equipe).',
                'instrucao_relato_de_dor' => 'Quando a pessoa contar que está com dor ou mal-estar, sem sinal de emergência: acolha e faça uma ou duas perguntas curtas (onde dói e desde quando), uma de cada vez; não diga o que pode ser nem o que fazer. Depois, pergunte se ela quer que você passe a conversa para a equipe e use repassar_para_atendente só quando ela disser que sim, com as respostas dela no resumo.',
                'regra_de_emergencia_geral' => 'Emergência: oriente o SAMU (192), pergunte se é uma emergência e, com o sim, use repassar_para_atendente com urgente: true, a qualquer hora.',
                'emergencia_aviso_ao_repassar_urgente' => 'Pronto: passei agora para a nossa equipe, como urgente. Se piorar ou se não houver resposta logo, não espere: ligue para o SAMU (192).',
                'emergencia_aviso_fora_do_horario' => 'Fora do horário de atendimento a equipe pode demorar a ver: se for grave, não espere a resposta e ligue para o 192.',
                'emergencia_resposta_ao_nao' => 'Tudo bem. Se mudar ou piorar, ligue para o SAMU (192) ou me avise por aqui. Posso ajudar em mais alguma coisa?',
                'apresentacao_da_secretaria' => 'Olá! Eu sou a {nome}. Respondo com ajuda de inteligência artificial e posso passar você para a nossa equipe a qualquer momento: é só escrever ATENDENTE. Por favor, não conte por aqui detalhes de saúde nem mande dados de cartão.{link}',
                'assuntos_proibidos' => ['diagnóstico, exames, remédios ou orientação de tratamento', 'política, religião, futebol e outros assuntos fora da empresa', 'dados de outras pessoas'],
                'roteiro_da_secretaria' => [
                    'Responda em mensagens curtas (até 3 frases para cada assunto perguntado), com acolhimento. Não se apresente: a apresentação já foi enviada.',
                    'Seu papel: tirar dúvidas sobre a {negocio} (serviços, profissionais, horários, endereço, como funciona) usando só os dados do sistema e as perguntas frequentes, e levar a pessoa a marcar um horário.',
                ],
                'roteiro_repasse_com_acoes' => 'Marcar, remarcar e cancelar só pelas ferramentas do sistema. Para um pedido que elas não fazem (não para uma dúvida que você não sabe responder), quando o {cliente} quiser negociar valores ou pagamento (desconto, parcelamento), falar de débito, documentos ou de um atendimento já feito, ou reclamar: pergunte se ele quer que você passe a conversa para a equipe e use a ferramenta repassar_para_atendente com o sim. Valores e formas de pagamento, só os que o sistema devolver. Se ele mesmo pedir para falar com uma pessoa, use na hora.',
                'roteiro_repasse_sem_acoes' => 'Você não marca, remarca nem cancela horários. Quando o {cliente} quiser marcar, remarcar ou cancelar, negociar valores ou pagamento (desconto, parcelamento), falar de débito, documentos ou de um atendimento já feito, ou reclamar: pergunte se ele quer que você passe a conversa para a equipe e use a ferramenta repassar_para_atendente com o sim. Se ele mesmo pedir para falar com uma pessoa, use na hora.',
                'o_que_posso_por_aqui' => 'Por aqui eu posso tirar as suas dúvidas sobre a {negocio}.',
                'o_que_posso_por_aqui_com_sistema' => 'Por aqui eu posso ver os seus horários, marcar, remarcar ou cancelar e tirar as suas dúvidas.',
                'palavras_de_saida' => ['sair', 'parar', 'pare', 'stop', 'descadastrar', 'nao quero mais receber', 'nao quero receber'],
                'confirmacao_de_saida' => 'Pronto! Você não vai mais receber nossas mensagens de novidades. Os avisos dos seus atendimentos continuam normalmente. Se mudar de ideia, é só responder VOLTAR.',
                'confirmacao_de_volta' => 'Que bom ter você de volta! Você voltará a receber nossas novidades. Para parar, responda SAIR.',
                'rodape_das_campanhas' => 'Para não receber mais nossas novidades, responda SAIR.',
                'aniversario_variacoes_felicitacao' => ['Feliz aniversário, {nome}! 🎉 Toda a equipe da {unidade} deseja um dia muito especial para você.', 'Parabéns, {nome}! 🥳 Que o seu novo ano seja cheio de alegrias. Um abraço da equipe da {unidade}.'],
                'aniversario_variacoes_brinde' => ['Feliz aniversário, {nome}! 🎁 Para comemorar o seu dia, a equipe da {unidade} preparou um brinde especial para você. É só apresentar o código {codigo_brinde} até {validade_brinde}.', 'Parabéns, {nome}! 🎉 Seu presente de aniversário está esperando por você na {unidade}. Mostre o código {codigo_brinde} até {validade_brinde}.'],
                'aniversario_variacoes_desconto' => ['Feliz aniversário, {nome}! 🎉 Para comemorar, você ganhou {desconto}% de desconto com o cupom {codigo_desconto}, válido até {validade_desconto}.'],
                'aniversario_texto_desconto_adicional' => 'Ou, se preferir, {desconto}% de desconto numa compra com o cupom {codigo_desconto}, válido até {validade_desconto}.',
                'aniversario_perguntas_de_fechamento' => [],
                'resultados_positivos' => ['Agendou visita', 'Fechamos vaga'],
                'resultados_outros' => ['Pediu informações', 'Assunto de familiar de residente', 'Outro assunto'],
                'campanhas_datas_sazonais' => [
                    'Janeiro Branco | Janeiro Branco é o mês de cuidar da saúde mental e emocional',
                    'Fevereiro Roxo | Fevereiro Roxo lembra a atenção ao lúpus, à fibromialgia e ao Alzheimer',
                    'Março Lilás | Março Lilás é o mês da prevenção do câncer do colo do útero',
                    'Dia Mundial da Saúde | Em abril tem o Dia Mundial da Saúde: um bom lembrete para cuidar de você',
                    'Dia das Mães | Neste Dia das Mães, um convite para cuidar de quem sempre cuida',
                    'Junho Vermelho | Junho Vermelho lembra que doar sangue salva vidas',
                    'Julho Amarelo | Julho Amarelo é o mês da prevenção das hepatites virais',
                    'Agosto Dourado | Agosto Dourado é o mês de incentivo ao aleitamento materno',
                    'Setembro Amarelo | Setembro Amarelo: falar sobre saúde emocional é um gesto de cuidado',
                    'Outubro Rosa | Outubro Rosa é o mês da prevenção do câncer de mama',
                    'Novembro Azul | Novembro Azul é o mês do cuidado com a saúde do homem',
                    'Dezembro Laranja | Dezembro Laranja lembra a proteção da pele contra o sol no verão',
                ],
                'campanhas_texto_sazonal' => 'Oi, {nome}! {texto_da_data}. Se quiser marcar um horário, é só responder por aqui.',
                'campanhas_texto_aniversariantes' => 'Oi, {nome}! Seu aniversário está chegando e toda a equipe já está torcendo por um novo ano com muita saúde. Conte com a gente!',
                'campanhas_titulo_reativacao' => 'Retomar os cuidados',
                'campanhas_texto_reativacao' => 'Oi, {nome}! Faz tempo que a gente não conversa. Que tal retomar os seus cuidados? Se quiser marcar um horário, é só responder por aqui.',
            ],
        ], 'areas' => []],

        // ==================================================================== Profissional autônomo
        ['codigo' => 'autonomo', 'nome' => 'Profissional autônomo', 'descricao' => 'Profissional autônomo que vende serviços e marca horários, com catálogo, cupons e cadastro próprio.', 'valores' => [
            'conectus' => [
                'termo_cliente' => ['singular' => 'cliente', 'plural' => 'clientes'],
                'termo_negocio' => ['singular' => 'negócio', 'plural' => 'negócios'],
                'termo_positivo' => ['singular' => 'resultado positivo', 'plural' => 'resultados positivos'],
                'nome_do_positivo_nos_indicadores' => 'Resultados positivos',
                'rotulo_do_funil_positivo' => 'Com resultado positivo',
                'rotulo_do_status_recusado' => 'Encerrado',
                'nome_da_assistente_nas_telas' => 'Secretária virtual',
                'palavra_da_assistente_nas_frases' => 'secretária',
                'rotulo_da_assistente_no_balao' => 'Atendente virtual',
                'recurso_catalogo' => true,
                'recurso_vendas' => false,
                'recurso_cupons' => true,
                'recurso_vip' => false,
                'recurso_metas' => false,
                'recurso_cadastro_proprio' => true,
                'de_cuidado' => false,
                'regra_de_emergencia_geral' => 'Emergência: oriente o SAMU (192), pergunte se é uma emergência e, com o sim, use repassar_para_atendente com urgente: true, a qualquer hora.',
                'emergencia_aviso_ao_repassar_urgente' => 'Pronto: passei agora para a nossa equipe, como urgente. Se piorar ou se não houver resposta logo, não espere: ligue para o SAMU (192).',
                'emergencia_aviso_fora_do_horario' => 'Fora do horário de atendimento a equipe pode demorar a ver: se for grave, não espere a resposta e ligue para o 192.',
                'emergencia_resposta_ao_nao' => 'Tudo bem. Se mudar ou piorar, ligue para o SAMU (192) ou me avise por aqui. Posso ajudar em mais alguma coisa?',
                'apresentacao_da_secretaria' => 'Olá! Eu sou a {nome}. Respondo com ajuda de inteligência artificial e posso passar você para a nossa equipe a qualquer momento: é só escrever ATENDENTE. Por favor, não conte por aqui detalhes de saúde nem mande dados de cartão.{link}',
                'assuntos_proibidos' => ['diagnóstico, exames, remédios ou orientação de tratamento', 'política, religião, futebol e outros assuntos fora da empresa', 'dados de outras pessoas'],
                'roteiro_da_secretaria' => [
                    'Responda em mensagens curtas (até 3 frases para cada assunto perguntado). Não se apresente: a apresentação já foi enviada. Faça no máximo 2 perguntas antes de mostrar produtos.',
                    'Quando o cliente quiser fechar a compra ou pedir algo que você não pode resolver (troca, entrega, pagamento, reclamação), pergunte se ele quer que você passe a conversa para a equipe e use a ferramenta repassar_para_atendente com o sim dele; se ele mesmo pedir para falar com uma pessoa, use na hora.',
                ],
                'o_que_posso_por_aqui' => 'Por aqui eu posso tirar as suas dúvidas e mostrar os nossos produtos.',
                'o_que_posso_por_aqui_com_sistema' => 'Por aqui eu posso tirar as suas dúvidas e mostrar os nossos produtos.',
                'palavras_de_saida' => ['sair', 'parar', 'pare', 'stop', 'cancelar', 'descadastrar', 'nao quero mais receber', 'nao quero receber'],
                'confirmacao_de_saida' => 'Pronto! Você não vai mais receber nossas mensagens de ofertas e novidades. Se mudar de ideia, é só responder VOLTAR.',
                'confirmacao_de_volta' => 'Que bom ter você de volta! Você voltará a receber nossas novidades. Para parar, responda SAIR.',
                'rodape_das_campanhas' => 'Para não receber mais nossas mensagens, responda SAIR.',
                'aniversario_variacoes_felicitacao' => ['Feliz aniversário, {nome}! 🎉 Toda a equipe da {unidade} deseja um dia muito especial para você.', 'Parabéns, {nome}! 🥳 Que o seu novo ano seja cheio de alegrias. Um abraço da equipe da {unidade}.'],
                'aniversario_variacoes_brinde' => ['Feliz aniversário, {nome}! 🎁 Para comemorar o seu dia, a equipe da {unidade} preparou um brinde especial para você. É só apresentar o código {codigo_brinde} até {validade_brinde}.', 'Parabéns, {nome}! 🎉 Seu presente de aniversário está esperando por você na {unidade}. Mostre o código {codigo_brinde} até {validade_brinde}.'],
                'aniversario_variacoes_desconto' => ['Feliz aniversário, {nome}! 🎉 Para comemorar, você ganhou {desconto}% de desconto com o cupom {codigo_desconto}, válido até {validade_desconto}.'],
                'aniversario_texto_desconto_adicional' => 'Ou, se preferir, {desconto}% de desconto numa compra com o cupom {codigo_desconto}, válido até {validade_desconto}.',
                'aniversario_perguntas_de_fechamento' => ['Quer que a gente já deixe tudo separado para você?', 'Posso ajudar em mais alguma coisa?'],
                'resultados_positivos' => ['Marcou horário', 'Fechou serviço'],
                'resultados_outros' => ['Sem fechamento', 'Outro assunto'],
                'campanhas_datas_sazonais' => [
                    'Volta às aulas | Prepare a volta às aulas com a gente',
                    'Carnaval | Carnaval chegando: venha se preparar',
                    'Dia da Mulher | Uma homenagem para elas no Dia da Mulher',
                    'Páscoa | Novidades de Páscoa esperando por você',
                    'Dia das Mães | O presente perfeito para o Dia das Mães',
                    'Dia dos Namorados | Surpreenda no Dia dos Namorados',
                    'Férias de julho | Férias de julho: aproveite as novidades',
                    'Dia dos Pais | Presentes especiais para o Dia dos Pais',
                    'Dia do Cliente | Dia do Cliente: você merece um carinho',
                    'Dia das Crianças | Alegria garantida no Dia das Crianças',
                    'Black Friday | A Black Friday está chegando',
                    'Natal | Os presentes de Natal estão aqui',
                ],
                'campanhas_texto_sazonal' => 'Oi, {nome}! {texto_da_data}. Venha conferir ou peça por aqui mesmo!',
                'campanhas_texto_aniversariantes' => 'Oi, {nome}! Seu aniversário está chegando e preparamos um carinho especial para você. Passe aqui para conferir as novidades!',
                'campanhas_titulo_reativacao' => 'Saudade de você',
                'campanhas_texto_reativacao' => 'Oi, {nome}! Faz tempo que a gente não conversa e sentimos sua falta. Temos novidades que são a sua cara: quer conhecer?',
            ],
        ], 'areas' => []],
    ],
];
