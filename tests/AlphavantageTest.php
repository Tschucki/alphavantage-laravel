<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tschucki\Alphavantage\Exceptions\ApiVolumeReached;
use Tschucki\Alphavantage\Facades\Alphavantage;

beforeEach(function () {
    config()->set('alphavantage.key', 'test-key');
    Http::preventStrayRequests();
});

it('registers the config file', function () {
    expect(config('alphavantage'))->toHaveKey('key');
});

it('sends the request with the configured api key', function () {
    Http::fake(['www.alphavantage.co/*' => Http::response(['Meta Data' => ['2. Symbol' => 'IBM']])]);

    expect(Alphavantage::timeSeries()->daily('IBM'))->toBe(['Meta Data' => ['2. Symbol' => 'IBM']]);

    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->hasHeader('Accept', 'application/json')
        && str_starts_with($request->url(), 'https://www.alphavantage.co/query?')
        && str_contains($request->url(), 'function=TIME_SERIES_DAILY&symbol=IBM&outputsize=compact&apikey=test-key'));
});

it('parses csv responses', function () {
    Http::fake(['www.alphavantage.co/*' => Http::response("symbol,name\r".PHP_EOL."IBM,International Business Machines\r")]);

    expect(Alphavantage::fundamentals()->listingStatus())->toBe([
        ['symbol' => 'IBM', 'name' => 'International Business Machines'],
    ]);
});

it('throws and remembers when the api volume is reached', function () {
    Http::fake(['www.alphavantage.co/*' => Http::response([
        'Information' => 'Thank you for using Alpha Vantage! Please contact premium@alphavantage.co if you are targeting a higher API call volume.',
    ])]);

    expect(fn () => Alphavantage::core()->quoteEndpoint('IBM'))->toThrow(ApiVolumeReached::class)
        ->and(Cache::get('alphavantage-api-limit'))->toBeInt();
});

it('throws on api errors', function () {
    Http::fake(['www.alphavantage.co/*' => Http::response(['Error Message' => 'Invalid API call.'])]);

    Alphavantage::core()->quoteEndpoint('IBM');
})->throws(RuntimeException::class, 'Invalid API call.');
