<?php

namespace Tests\Unit\Domains\Mcp;

use App\Domains\Mcp\DashboardServer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ToolListPageSizeTest extends TestCase
{
    public function test_every_tool_fits_on_the_first_tools_list_page(): void
    {
        $defaults = (new ReflectionClass(DashboardServer::class))->getDefaultProperties();
        $tools = $defaults['tools'];
        $page = $defaults['defaultPaginationLength'];
        $max = $defaults['maxPaginationLength'];

        $this->assertIsArray($tools);
        $this->assertIsInt($page);
        $this->assertIsInt($max);
        $this->assertGreaterThanOrEqual(count($tools), $page);
        $this->assertLessThanOrEqual($max, $page);
    }
}
