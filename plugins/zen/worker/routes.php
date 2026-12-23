<?php
# Пинк коллектора без сессии и CSRF. Токен проверяет Collect::ping.
Route::match(['get', 'post'], '/zen/worker/api/Collect:ping', function () {
    return App::call('Zen\Worker\Api\Collect@ping');
});

Route::group(['middleware' => 'web'], function () {
    # Api gateway
    Route::match(['get', 'post'], '/zen/worker/api/{class}:{method}', function ($class, $method) {
        if(!$class || !$method) die;
        $class = ucfirst($class);
        $action = "$class@$method";
        return App::call('Zen\Worker\Api\\'.$action);
    });
});
