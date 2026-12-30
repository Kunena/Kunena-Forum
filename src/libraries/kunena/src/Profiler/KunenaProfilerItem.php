<?php

/**
 * Kunena Component
 *
 * @package        Kunena.Framework
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Profiler;

\defined('_JEXEC') or die();

/**
 * @since   Kunena 6.0
 */
class KunenaProfilerItem
{
    /**
     * @var array|KunenaProfilerItem[]
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $start = [];
    /**
     * @var string
     * @since Kunena 6.0
     */
    public mixed $name = null;
    /**
     * @var float
     * @since Kunena 6.0
     */
    public mixed $total = null;
    /**
     * @var int
     * @since Kunena 6.0
     */
    public mixed $calls = null;
    /**
     * @since Kunena 6.0
     */
    private ?float $external = null;

    /**
     * @var     float  Net memory (bytes) which was allocated during the profiled calls.
     * @since   Kunena 8.0
     */
    public mixed $memory = 0.0;

    /**
     * @var     array  The single calls: [start in ms since the start of the request, duration in ms, name of the caller]; the first 300.
     * @since   Kunena 8.0
     */
    public array $log = [];

    /**
     * @var     array  Number of calls by the name of the profiled item which made the call.
     * @since   Kunena 8.0
     */
    public array $callers = [];

    /**
     * @var     array  Callers of the open calls.
     * @since   Kunena 8.0
     */
    protected array $openCallers = [];

    /**
     * @var     array  Memory usage at the start of the open calls.
     * @since   Kunena 8.0
     */
    protected array $memoryStart = [];

    /**
     * @param   string  $name  name
     *
     * @since   Kunena 6.0
     */
    public function __construct(string $name)
    {
        $this->name     = $name;
        $this->calls    = 0;
        $this->total    = 0.0;
        $this->external = 0.0;
    }

    /**
     * @param   float  $delta  delta
     *
     * @since   Kunena 6.0
     */
    public function external(float $delta): void
    {
        $this->external += $delta;
    }

    /**
     * @since   Kunena 6.0
     */
    public static function getAll(): array
    {
        return self::$_instances;
    }

    /**
     * @param   string  $name  name
     *
     * @since   Kunena 6.0
     */
    public static function getInstance(string $name): self
    {
        if (empty(self::$_instances[$name])) {
            self::$_instances[$name] = new self($name);
        }

        return self::$_instances[$name];
    }

    /**
     * @since   Kunena 6.0
     */
    public function getInternalTime(): float
    {
        return $this->total - $this->external;
    }

    /**
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    public function getStartTime()
    {
        return end($this->start);
    }

    /**
     * @since   Kunena 6.0
     */
    public function getTotalTime(): float
    {
        return $this->total;
    }

    /**
     * @param   float   $starttime  start time
     * @param   string  $parent     The caller, for the call counts.
     *
     * @since   Kunena 6.0
     */
    public function start($starttime, string $parent = ''): float
    {
        $this->calls++;
        $this->openCallers[]    = $parent;
        $this->callers[$parent] = ($this->callers[$parent] ?? 0) + 1;
        $this->start[]          = $starttime;
        $this->memoryStart[]    = memory_get_usage();

        return $starttime;
    }

    /**
     * @param   float  $stoptime  stop time
     *
     * @since   Kunena 6.0
     */
    public function stop($stoptime): float
    {
        $starttime   = array_pop($this->start);
        $memoryStart = array_pop($this->memoryStart);
        $parent      = (string) array_pop($this->openCallers);

        if ($memoryStart !== null) {
            $this->memory += memory_get_usage() - $memoryStart;
        }

        if (!$starttime || !$stoptime) {
            return 0.0;
        }

        $delta       = $stoptime - $starttime;
        $this->total += $delta;

        if (\count($this->log) < 300) {
            $origin      = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? $starttime);
            $this->log[] = [round(($starttime - $origin) * 1000, 3), round($delta * 1000, 3), $parent];
        }

        return $delta;
    }
}
