<?php

use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Sistema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** As migrations depois da Etapa 1 (as da Etapa 2 em diante, de 2026_12_17 para cá). */
function migrationsDepoisDaEtapa1(): int
{
    return count(array_filter(glob(database_path('migrations/*.php')) ?: [], fn (string $f) => strcmp(basename($f), '2026_12_17') >= 0));
}

it('migrates the Etapa 1 data without deleting companies, systems, contracts, groups, users or records', function () {
    // Volta o banco ao fim da Etapa 1.
    Artisan::call('migrate:rollback', ['--step' => migrationsDepoisDaEtapa1(), '--force' => true]);
    expect(Schema::hasTable('tipos_de_empresa'))->toBeTrue()
        ->and(Schema::hasColumn('contratacoes', 'identificador'))->toBeFalse();

    // Dados como os da demonstração: 1 usuário, 1 grupo, a empresa "0001" (tipo, 4 áreas, Encorpus com
    // Conectus, Suporte e Enfeites dentro) e uma empresa antiga com o código curto ("spazio").
    $sistemas = DB::table('sistemas')->pluck('id', 'codigo');
    DB::table('onde_pode_ligar')->insertOrIgnore([
        ['sistema_id' => $sistemas['suporte'], 'dentro_de_id' => $sistemas['encorpus']],
        ['sistema_id' => $sistemas['enfeites'], 'dentro_de_id' => $sistemas['encorpus']],
    ]);
    $usuario = DB::table('usuarios')->insertGetId(['nome' => 'Pessoa', 'email' => 'pessoa@markcel.test', 'papel' => 'administrador', 'ativo' => true, 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('tipos_de_empresa')->insert([['id' => 1, 'codigo' => 'loja', 'nome' => 'Loja'], ['id' => 2, 'codigo' => 'clinica', 'nome' => 'Clínica']]);
    $areas = collect(['A', 'B', 'C', 'D'])->map(fn ($n) => DB::table('areas_de_atuacao')->insertGetId(['tipo_de_empresa_id' => 2, 'nome' => "Área {$n}"]));
    $grupo = DB::table('grupos_de_empresas')->insertGetId(['nome' => 'Grupo da demonstração']);
    $demo = DB::table('empresas')->insertGetId(['codigo' => '0001', 'nome' => 'Clínica da demonstração', 'tipo_de_empresa_id' => 2, 'grupo_id' => $grupo, 'situacao' => 'ativa', 'created_at' => now()]);
    $antiga = DB::table('empresas')->insertGetId(['codigo' => 'spazio', 'nome' => 'Spazio', 'tipo_de_empresa_id' => 1, 'situacao' => 'ativa', 'created_at' => now()]);
    foreach ($areas as $i => $area) {
        DB::table('areas_da_empresa')->insert(['empresa_id' => $demo, 'area_de_atuacao_id' => $area, 'principal' => $i === 0]);
    }
    $encorpus = DB::table('contratacoes')->insertGetId(['empresa_id' => $demo, 'sistema_id' => $sistemas['encorpus'], 'ligado' => true]);
    foreach (['conectus', 'suporte', 'enfeites'] as $codigo) {
        DB::table('contratacoes')->insert(['empresa_id' => $demo, 'sistema_id' => $sistemas[$codigo], 'dentro_de_id' => $encorpus, 'ligado' => true]);
    }
    DB::table('contratacoes')->insert(['empresa_id' => $antiga, 'sistema_id' => $sistemas['encorpus'], 'ligado' => true]);
    $item = DB::table('itens_configuraveis')->insertGetId(['sistema_id' => $sistemas['conectus'], 'chave' => 'x', 'rotulo' => 'X', 'especie' => 'texto']);
    DB::table('valores_configurados')->insert(['item_configuravel_id' => $item, 'tipo_de_empresa_id' => 2, 'valor' => json_encode('y')]);
    for ($i = 0; $i < 26; $i++) {
        DB::table('registros')->insert(['usuario_id' => $usuario, 'quem' => 'Pessoa', 'origem' => 'tela', 'acao' => 'teste', 'descricao' => "Registro {$i}", 'created_at' => now()]);
    }

    $antes = collect(['usuarios', 'empresas', 'sistemas', 'contratacoes', 'grupos_de_empresas', 'registros'])
        ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();

    // Migra o resto (a Etapa 2 em diante).
    expect(Artisan::call('migrate', ['--force' => true]))->toBe(0);

    $depois = collect(array_keys($antes))->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    expect($depois)->toBe($antes)
        ->and($antes['registros'])->toBe(26)
        ->and(Schema::hasTable('tipos_de_empresa'))->toBeFalse()
        ->and(Schema::hasTable('areas_de_atuacao'))->toBeFalse()
        ->and(Schema::hasTable('areas_da_empresa'))->toBeFalse()
        ->and(Schema::hasTable('itens_configuraveis'))->toBeFalse()
        ->and(Schema::hasTable('valores_configurados'))->toBeFalse()
        ->and(Schema::hasColumn('empresas', 'tipo_de_empresa_id'))->toBeFalse();

    // O código de 4 dígitos fica; o antigo ganha o próximo livre e vira o identificador das contratações.
    expect(Empresa::query()->find($demo)->codigo)->toBe('0001')
        ->and(Empresa::query()->find($demo)->grupo_id)->toBe($grupo)
        ->and(Empresa::query()->find($antiga)->codigo)->toBe('0002')
        ->and(Contratacao::query()->where('empresa_id', $antiga)->value('identificador'))->toBe('spazio')
        ->and(Contratacao::query()->where('empresa_id', $antiga)->value('situacao_da_ativacao')->value)->toBe('antiga')
        ->and(Contratacao::query()->where('empresa_id', $demo)->whereNotNull('identificador')->count())->toBe(0)
        ->and(Contratacao::query()->where('empresa_id', $demo)->where('ligado', true)->count())->toBe(4);

    // A carga da Etapa 2: os módulos do Conectus e o "pede o administrador" do Encorpus.
    expect(Sistema::query()->where('codigo', 'conectus')->firstOrFail()->modulos()->count())->toBe(6)
        ->and(Sistema::query()->where('codigo', 'encorpus')->value('pede_administrador'))->toBeTrue()
        ->and(DB::table('onde_pode_ligar')->where('sistema_id', $sistemas['suporte'])->count())->toBe(0)
        ->and(DB::table('onde_pode_ligar')->where('sistema_id', $sistemas['conectus'])->count())->toBe(1);
});
