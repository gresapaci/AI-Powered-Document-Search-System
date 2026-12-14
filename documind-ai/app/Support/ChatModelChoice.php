<?php

namespace App\Support;

class ChatModelChoice
{
    public ?string $model = null;

    public function run(string $model, callable $callback): mixed
    {
        $previous = $this->model;
        $this->model = $model;
        try {
            return $callback();
        } finally {
            $this->model = $previous;
        }
    }
}
