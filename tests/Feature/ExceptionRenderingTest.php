<?php

it('renders errors as json even when the client does not ask for json', function () {
    $response = $this->get('/missing-page')->assertNotFound();

    expect($response->headers->get('Content-Type'))->toContain('application/json');
});
