# Padrões de interface do Ecossistema

Os mesmos do Encorpus e do Conectus. Toda tela nova já nasce assim.

- **Barra de ações (padrão obrigatório em tudo o que grava):** toda tela e toda janela que salva, grava, cria ou cancela usa o `components/BarraDeAcoes.vue`, o mesmo componente no Encorpus, no Conectus e no Ecossistema. Nenhum botão de salvar ou cancelar fica solto no fim do formulário.
    - **Na tela:** a barra é fixa embaixo, translúcida, na largura toda da área de conteúdo (respeita o menu lateral) e sempre à vista enquanto a página rola; reserva o espaço dela no fim, então o último campo nunca fica coberto. No Conectus aberto dentro do Encorpus, fica no pé da parte do quadro que a pessoa vê.
    - **Na janela (diálogo):** `janela`, no lugar do rodapé, com os mesmos botões, nomes, balões e reatividade. O título fica fixo no alto e o rodapé (a barra, ou os botões da ação nas janelas que executam uma ação) fica fixo embaixo, sempre à vista; só o miolo rola quando não cabe. Quem cuida disso são o `DialogHeader` e o `DialogFooter`: todo botão de rodapé de janela vai dentro do `DialogFooter`.
    - **Cor:** no tema escuro, a barra é `hsl(190 26% 13%)`, opaca; no claro, translúcida (`bg-primary-soft/85`).
    - **Nomes:** os dois principais são sempre "Descartar" e "Salvar" (nunca "Cancelar", "Criar cadastro", "Salvar alterações" e afins). Outros botões que a tela já tem vão para a mesma barra (slot `acoes`), com o nome que têm.
    - **Balões:** criando, "Descarta a criação deste registro." e "Cria um novo cadastro de {registro}."; alterando, "Descarta as alterações neste registro." e "Salva as alterações neste cadastro de {registro}.". O `registro` vem da tela, por parâmetro.
    - **Reatividade:** os dois nascem desativados e só se ativam com alguma alteração (`alterado`, em geral o `form.isDirty`); desfazer à mão, salvar ou descartar desativa de novo.
    - **Descartar:** na alteração, devolve os valores gravados e continua na tela; na criação, limpa o que foi digitado.
    - **Uma barra por tela:** a tela com mais de um formulário tem uma barra só, que salva tudo o que foi alterado.
    - **Sem barra:** o que grava na hora (chave liga/desliga, arrastar para ordenar, botão de ação de uma linha) continua gravando na hora.
