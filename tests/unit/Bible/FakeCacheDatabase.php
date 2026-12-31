<?php

/**
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use Joomla\Database\DatabaseInterface;

/**
 * A database that answers every query with what a test set.
 *
 * The query builder accepts any chain; `$row` is what loadObject() returns,
 * `$rows` what loadObjectList() returns and `$value` what loadResult() returns.
 *
 * @since  __DEPLOY_VERSION__
 */
final class FakeCacheDatabase implements DatabaseInterface
{
    /**
     * The row loadObject() returns.
     *
     * @var    object|null
     * @since  __DEPLOY_VERSION__
     */
    public ?object $row = null;

    /**
     * The rows loadObjectList() returns.
     *
     * @var    list<object>
     * @since  __DEPLOY_VERSION__
     */
    public array $rows = [];

    /**
     * The value loadResult() returns.
     *
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    public mixed $value = '';

    /**
     * A query.
     *
     * @param   bool  $new  Ignored
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getQuery($new = false)
    {
        return $this->createQuery();
    }

    /**
     * A query that takes any method chain.
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    public function createQuery()
    {
        return new class () {
            /**
             * Accept any builder call.
             *
             * @param   string  $name       Method
             * @param   array   $arguments  Arguments
             *
             * @return  $this
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __call(string $name, array $arguments)
            {
                return $this;
            }
        };
    }

    /**
     * A name, unquoted.
     *
     * @param   mixed  $name  A name
     * @param   mixed  $as    Ignored
     *
     * @return  mixed
     *
     * @since   __DEPLOY_VERSION__
     */
    public function quoteName($name, $as = null)
    {
        return $name;
    }

    /**
     * A value, as a string.
     *
     * @param   mixed  $text  A value
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    public function quote($text): string
    {
        return "'" . $text . "'";
    }

    /**
     * Accept a query.
     *
     * @param   mixed  $query   The query
     * @param   int    $offset  Ignored
     * @param   int    $limit   Ignored
     *
     * @return  $this
     *
     * @since   __DEPLOY_VERSION__
     */
    public function setQuery($query, $offset = 0, $limit = 0)
    {
        return $this;
    }

    /**
     * The rows a test set.
     *
     * @param   string  $key    Ignored
     * @param   string  $class  Ignored
     *
     * @return  list<object>
     *
     * @since   __DEPLOY_VERSION__
     */
    public function loadObjectList($key = '', $class = 'stdClass')
    {
        return $this->rows;
    }

    /**
     * The row a test set.
     *
     * @return  object|null
     *
     * @since   __DEPLOY_VERSION__
     */
    public function loadObject()
    {
        return $this->row;
    }

    /**
     * The value a test set.
     *
     * @return  mixed
     *
     * @since   __DEPLOY_VERSION__
     */
    public function loadResult()
    {
        return $this->value;
    }
}
