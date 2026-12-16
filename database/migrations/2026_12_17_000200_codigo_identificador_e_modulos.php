<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 2:
 * - o código da empresa vira numérico de 4 dígitos ("0001"), gerado pelo Ecossistema. Quem já tem
 *   código de 4 dígitos fica com ele; as outras ganham o próximo número livre, na ordem do id. O
 *   código antigo (o identificador curto) passa para as contratações da empresa;
 * - a contratação ganha o identificador no sistema (o slug), os módulos ligados, a demonstração e
 *   a situação da ativação;
 * - o sistema ganha o endereço e o segredo da API e a lista de módulos;
 * - um item que é só Serviço pode ser ligado em qualquer Sistema: as linhas de "onde pode ligar"
 *   dele saem (o Subsistema continua dizendo onde pode ligar).
 * Nenhuma empresa, sistema, contratação, grupo, usuário ou registro é apagado.
 */
return new class extends Migration
{
    private const IDENTIFICADOR = '/^[a-z][a-z0-9-]{1,39}$/';

    public function up(): void
    {
        Schema::table('sistemas', function (Blueprint $table) {
            $table->string('endereco_da_api', 255)->nullable()->after('e_servico');
            $table->text('segredo_da_api')->nullable()->after('endereco_da_api');
            $table->boolean('pede_administrador')->default(false)->after('segredo_da_api');
            $table->jsonb('estado')->nullable()->after('pede_administrador');
            $table->timestamp('estado_lido_em')->nullable()->after('estado');
        });

        Schema::create('modulos_do_sistema', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sistema_id')->constrained('sistemas')->cascadeOnDelete();
            $table->string('chave', 60);
            $table->string('nome', 120);
            $table->text('descricao')->nullable();
            $table->unsignedInteger('ordem')->default(0);
            // A última leitura do sistema (Atualizar do sistema) não trouxe este módulo.
            $table->boolean('fora_do_sistema')->default(false);
            $table->timestamps();
            $table->unique(['sistema_id', 'chave']);
        });

        Schema::table('contratacoes', function (Blueprint $table) {
            $table->string('identificador', 40)->nullable()->after('dentro_de_id');
            // Só os módulos desligados ({"chave": false}); o ausente está ligado.
            $table->jsonb('modulos')->default('{}')->after('ligado');
            $table->boolean('demonstracao')->default(false)->after('modulos');
            $table->string('situacao_da_ativacao', 20)->default('nao_ativada')->after('demonstracao');
            $table->timestamp('ativada_em')->nullable()->after('situacao_da_ativacao');
            // Token e segredo dos avisos da ligação (subsistema), cifrados. Nunca vão à tela.
            $table->text('credenciais')->nullable()->after('ativada_em');
            $table->timestamp('enviada_em')->nullable()->after('credenciais');
            $table->text('erro_no_envio')->nullable()->after('enviada_em');
        });

        DB::statement('create unique index contratacoes_sistema_identificador_unico on contratacoes (sistema_id, identificador) where identificador is not null');

        $this->renumerarEmpresas();
        $this->tirarOndeLigarDosServicos();
    }

    private function renumerarEmpresas(): void
    {
        $empresas = DB::table('empresas')->orderBy('id')->get(['id', 'codigo']);
        $usados = [];

        foreach ($empresas as $e) {
            if (preg_match('/^\d{4}$/', (string) $e->codigo)) {
                $usados[(int) $e->codigo] = true;
            }
        }

        $proximo = 1;

        foreach ($empresas as $e) {
            $antigo = (string) $e->codigo;

            if (preg_match('/^\d{4}$/', $antigo)) {
                continue;
            }

            while (isset($usados[$proximo])) {
                $proximo++;
            }

            $usados[$proximo] = true;
            DB::table('empresas')->where('id', $e->id)->update(['codigo' => str_pad((string) $proximo, 4, '0', STR_PAD_LEFT)]);

            // O código antigo era o identificador curto da empresa nos sistemas: vira o
            // identificador das contratações dela (ligadas do jeito antigo).
            if (preg_match(self::IDENTIFICADOR, $antigo)) {
                $contratacoes = DB::table('contratacoes')->where('empresa_id', $e->id)->get(['id', 'sistema_id']);

                foreach ($contratacoes as $c) {
                    $ocupado = DB::table('contratacoes')->where('sistema_id', $c->sistema_id)->where('identificador', $antigo)->exists();

                    if (! $ocupado) {
                        DB::table('contratacoes')->where('id', $c->id)->update(['identificador' => $antigo, 'situacao_da_ativacao' => 'antiga']);
                    }
                }
            }
        }
    }

    private function tirarOndeLigarDosServicos(): void
    {
        $servicos = DB::table('sistemas')->where('e_servico', true)->where('e_subsistema', false)->pluck('id');
        DB::table('onde_pode_ligar')->whereIn('sistema_id', $servicos)->delete();
    }

    public function down(): void
    {
        DB::statement('drop index if exists contratacoes_sistema_identificador_unico');

        Schema::table('contratacoes', function (Blueprint $table) {
            $table->dropColumn(['identificador', 'modulos', 'demonstracao', 'situacao_da_ativacao', 'ativada_em', 'credenciais', 'enviada_em', 'erro_no_envio']);
        });

        Schema::dropIfExists('modulos_do_sistema');

        Schema::table('sistemas', function (Blueprint $table) {
            $table->dropColumn(['endereco_da_api', 'segredo_da_api', 'pede_administrador', 'estado', 'estado_lido_em']);
        });
    }
};
