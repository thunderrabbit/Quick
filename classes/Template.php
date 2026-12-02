<?php

class Template
{
    protected string $template_location;

    /** @var array<string, mixed> what the template sees as local variables */
    protected array $vars;

    // Encapsulates superglobals e.g. $SESSION, $REQUEST, etc (misspelled in this comment to keep searches clean)
    protected ?\Mlaphp\Request $mla_request = null;

    /**
     * @param \Security\CSRFProtectaroo|null $csrf Reaches the template as $csrf: a form
     *        writes <?= $csrf->field() ?>, a fetch() caller json_encode($csrf->getToken()).
     */
    public function __construct(
        \Config $config,
        private readonly ?\Security\CSRFProtectaroo $csrf = null,
    ) {
        $this->template_location = "{$config->app_path}/templates";

        $this->vars = [];
    }

    public function setTemplate(string $template_file): void
    {
        $this->template_location = $this->template_location . "/" . $template_file;
    }

    /**
     * Summary of set
     * @param string $name
     * @param mixed $value mixed so array of file names can be passed in /list/index.php
     * @return void
     */
    public function set(string $name, mixed $value): void
    {
        $this->vars[$name] = $value;
    }

    public function echoToScreen(): void
    {
        echo $this->loadTemplate();// Return the contents
    }

    protected function loadTemplate(): string|false
    {
        $charEncode = "UTF-8";
        extract($this->vars);           // Extract the vars to local namespace
        $csrf = $this->csrf;            // After extract(), so a set('csrf') cannot replace it

        ob_start();                     // Start output buffering

        include($this->template_location);  // Include the file

        $ob_result = ob_get_clean();


        return $ob_result;
    }
}
