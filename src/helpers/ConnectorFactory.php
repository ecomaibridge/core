<?php
/*
 * EcomAIBridge - Open Source AI Bridge for Ecommerce
 * Copyright (C) 2026 Prasad R Bapat / EcomAIBridge
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */
/**
 * EcomAIBridge - Connector Factory
 *
 * Creates the appropriate connector based on platform configuration.
 */

class ConnectorFactory
{
    /**
     * Create a connector instance for the configured platform.
     */
    public static function create(): ConnectorInterface
    {
        $platform = Config::get('platform');
        $db = getDatabase();

        switch ($platform) {
            case PLATFORM_WOOCOMMERCE:
                $wooConfig = Config::get('platform_config.woocommerce', []);
                return new WooConnector($db, $wooConfig);

            case PLATFORM_OPENCART:
                $ocConfig = Config::get('platform_config.opencart', []);
                return new OpenCartConnector($db, $ocConfig);

            case PLATFORM_PRESTASHOP:
                $psConfig = Config::get('platform_config.prestashop', []);
                return new PrestaShopConnector($db, $psConfig);

            default:
                throw new ConnectorException("Unsupported platform: {$platform}");
        }
    }
}
