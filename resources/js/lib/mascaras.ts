/**
 * Máscaras de telefone (as mesmas do Perennus). O servidor (`App\Support\Contatos\Telefone`)
 * normaliza o que chega: aceita o valor mascarado e o puro.
 */

export function somenteDigitos(valor: string): string {
    return valor.replace(/\D/g, '');
}

function aplicarPadrao(caracteres: string, padrao: string): string {
    let resultado = '';
    let indice = 0;

    for (const simbolo of padrao) {
        if (indice >= caracteres.length) {
            break;
        }

        if (simbolo === '#') {
            resultado += caracteres[indice++];
        } else {
            resultado += simbolo;
        }
    }

    return resultado;
}

/** Celular: (11) 98765-4321, até 11 dígitos. A máscara só formata; o servidor confere. */
export function mascararCelular(valor: string): string {
    return aplicarPadrao(somenteDigitos(valor).slice(0, 11), '(##) #####-####');
}

/** Fixo ou celular: (11) 3333-4444 ou (11) 98765-4321, até 11 dígitos. */
export function mascararTelefone(valor: string): string {
    const digitos = somenteDigitos(valor).slice(0, 11);

    return aplicarPadrao(
        digitos,
        digitos.length > 10 ? '(##) #####-####' : '(##) ####-####',
    );
}
