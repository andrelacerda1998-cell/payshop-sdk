<?php

/*
 * Gravar o cartão de uma empresa (Piquet Business) cria uma ordem com 3DS e com
 * os seus próprios endereços de retorno. As ordens de serviço continuam como
 * sempre foram: sem 3DS pedido e com as rotas da configuração.
 */

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Route;
use RwInteractive\PayshopSdk\Api\Payments\PaymentOrder as PaymentOrderApi;
use RwInteractive\PayshopSdk\Enums\Payment\OperationType;

/** Cria uma ordem com cartão, sem rede, e devolve o corpo enviado ao Payshop. */
function corpoDaOrdemComCartao(array $extra = []): array
{
    $pedidos = [];
    $pilha = HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode(['order' => ['uuid' => 'o-1']])),
    ]));
    $pilha->push(Middleware::history($pedidos));

    PaymentOrderApi::make()->withClient(new Client(['handler' => $pilha]))->createWithCreditCard(
        OperationType::AUTHORIZATION, 0, 'Cartão', now()->addMinutes(30), 'c-1', ['service' => 7], [], ...$extra,
    );

    return json_decode((string) $pedidos[0]['request']->getBody(), true);
}

beforeEach(function () {
    Route::get('/pago', fn () => 'ok')->name('pago');
    Route::get('/falhou', fn () => 'ko')->name('falhou');
    config()->set('payshop-sdk.url.success', 'pago');
    config()->set('payshop-sdk.url.failure', 'falhou');
});

it('por omissão a ordem vai sem 3DS e com as rotas da configuração', function () {
    $corpo = corpoDaOrdemComCartao();

    expect($corpo['secure'])->toBeFalse()
        ->and($corpo['url_ok'])->toContain('/pago?')->toContain('service=7')->toContain('signature=')
        ->and($corpo['url_ko'])->toContain('/falhou?')->toContain('service=7')->toContain('signature=');
});

it('a ordem segura pede 3DS e volta aos endereços de quem a criou', function () {
    $corpo = corpoDaOrdemComCartao([
        'secure' => true,
        'urlOk' => 'https://exemplo.pt/cartao/ok',
        'urlKo' => 'https://exemplo.pt/cartao/erro',
    ]);

    expect($corpo['secure'])->toBeTrue()
        ->and($corpo['url_ok'])->toBe('https://exemplo.pt/cartao/ok')
        ->and($corpo['url_ko'])->toBe('https://exemplo.pt/cartao/erro');
});
