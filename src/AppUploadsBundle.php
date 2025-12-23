<?php

namespace Webgiciel2\AppUploadsBundle;

use Symfony\Component\HttpKernel\Bundle\Bundle;

class AppUploadsBundle extends Bundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}