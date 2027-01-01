<?php

defined('_JEXEC') or die;

use ClickTT\Plugin\Content\TtVerein\Extension\TtVerein;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class() implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            $container->lazy(
                TtVerein::class,
                function (Container $container): TtVerein {
                    $config = (array) PluginHelper::getPlugin('content', 'tt_verein');
                    $plugin = new TtVerein($config);
                    $plugin->setApplication(Factory::getApplication());

                    return $plugin;
                }
            )
        );
    }
};
