<?php

declare(strict_types=1);

namespace WpX402\WpX402\Api;

use JsonException;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Utils\AbstractSingleton;
use function apply_filters;
use function is_array;
use function is_wp_error;
use function json_decode;
use function sprintf;
use function wp_remote_get;
use function wp_remote_retrieve_body;
use const JSON_THROW_ON_ERROR;
use const WEEK_IN_SECONDS;

/**
 * Class Bots
 * @package WpX402\WpX402\Api
 */
class Bots extends AbstractSingleton
{

    use TransientsTrait;

    /**
     * Filters the AI agents (bots), keyed by the name to find in a User-Agent header.
     */
    public const string FILTER_AGENTS = 'wp_x402_agents';
    protected const string PREFIX = '_x402_agents_';
    protected const string ROBOTS = 'ai-robots-txt/ai.robots.txt/refs/heads/main/robots.json';

    /**
     * Return the AI agents (bots): ai.robots.txt's list, cached for a week, then filtered. The filter runs on every
     * call, after the cache, so a change to it shows up without clearing the cache.
     * @return array<string, array<string, mixed>>
     */
    public static function getAgents(): array
    {
        $instance = self::getInstance();
        $transient = $instance->getTransientKey(self::getRobotsUrl(), self::PREFIX);
        $robots = $instance->getTransient($transient);
        if (!is_array($robots)) {
            $robots = self::fetchAgents();
            if ($robots !== []) {
                $instance->setTransient($transient, $robots, WEEK_IN_SECONDS);
            }
        }

        /**
         * Filter the AI agents (bots) that the paywall charges.
         * Each key is a name to find in a User-Agent header (case-insensitive); each value is that agent's details
         * from ai.robots.txt (operator, function, description), which the paywall doesn't read.
         * The list is empty when it couldn't be downloaded.
         * @param array<string, array<string, mixed>> $robots
         */
        $agents = apply_filters(self::FILTER_AGENTS, $robots);

        return is_array($agents) ? $agents : [];
    }

    /**
     * Download ai.robots.txt's list.
     * @return array<string, array<string, mixed>> Empty when the request or its JSON fails.
     */
    private static function fetchAgents(): array
    {
        $response = wp_remote_get(self::getRobotsUrl());
        if (is_wp_error($response)) {
            return [];
        }

        try {
            $robots = json_decode(wp_remote_retrieve_body($response), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($robots) ? $robots : [];
    }

    /**
     * Return the raw GitHub User Content URL.
     * @return string
     */
    private static function getRobotsUrl(): string
    {
        return sprintf('https://raw.githubusercontent.com/%s', self::ROBOTS);
    }
}
