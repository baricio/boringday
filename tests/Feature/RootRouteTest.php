<?php

it('returns an ok status on the root route', function () {
    $this->getJson('/')
        ->assertOk()
        ->assertExactJson(['status' => 'ok']);
});
