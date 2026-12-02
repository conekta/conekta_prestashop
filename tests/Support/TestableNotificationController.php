<?php

use Conekta\Api\PlansApi;

class TestableNotificationController extends ConektaNotificationModuleFrontController
{
    public $body;

    public $plansApi;

    public function __construct($module, $plansApi)
    {
        $this->module = $module;
        $this->plansApi = $plansApi;
    }

    protected function getJsonData()
    {
        return json_decode($this->body);
    }

    protected function getApiPlanInstance(): PlansApi
    {
        return $this->plansApi;
    }
}
