<?php
/**
 * Enlight
 *
 * LICENSE
 *
 * This source file is subject to the new BSD license that is bundled
 * with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://enlight.de/license
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@shopware.de so we can send you a copy immediately.
 *
 * @category   Enlight
 * @copyright  Copyright (c) 2011, shopware AG (http://www.shopware.de)
 * @license    http://enlight.de/license     New BSD License
 */

// Modified by the nuevo5 project (HQ GmbH and contributors)
// since 2026-12-12; see CHANGELOG.md and the Git history for details.

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Cron\CronjobRuns;
use Nuevo5\Components\Cron\RunTracking;
use Nuevo5\Components\Dbal\SerializedText;

/**
 * Database adapter for the cron job component.
 *
 * This adapter allows you to implement cron tasks in your application.
 * The adapter handles all action between the controller and database.
 */
class Enlight_Components_Cron_Adapter_DBAL implements Enlight_Components_Cron_Adapter, RunTracking
{
    /**
     * Database table name. Here are the Jobs are stored
     *
     * @var string
     */
    protected $tableName = 's_crontab';

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var Enlight_Components_Cron_Job[]|null
     */
    private $allJobsList;

    /**
     * @var Enlight_Components_Cron_Job[]|null
     */
    private $overdueJobsList;

    /**
     * Ids of the jobs whose lock this connection holds
     *
     * @var array<int, true>
     */
    private $trackedRuns = [];

    public function __construct(Doctrine\DBAL\Connection $connection)
    {
        $this->connection = $connection;
    }

    /**
     * {@inheritdoc}
     */
    public function updateJob(Enlight_Components_Cron_Job $job)
    {
        $data = [];
        $data['action'] = $job->getAction();
        $data[$this->connection->quoteIdentifier('interval')] = $job->getInterval();
        $data['data'] = SerializedText::encode($job->getData());
        $data['active'] = $job->getActive() ? '1' : '0';
        $data['next'] = $job->getNext() ? $job->getNext()->toString('YYYY-MM-dd HH:mm:ss') : null;
        $data['start'] = $job->getStart() ? $job->getStart()->toString('YYYY-MM-dd HH:mm:ss') : null;
        $data['end'] = $job->getEnd() ? $job->getEnd()->toString('YYYY-MM-dd HH:mm:ss') : null;
        $data['disable_on_error'] = $job->getDisableOnError() ? '1' : '0';
        $data['name'] = $job->getName();

        if ($job->getId() === null) {
            $this->connection->insert($this->tableName, $data);
        } else {
            $this->connection->update(
                $this->tableName,
                $data,
                ['id' => $job->getId()]
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function startJob(Enlight_Components_Cron_Job $job)
    {
        $job->setStart();
        $this->updateJob($job);

        return $this->connection->update(
            $this->tableName,
            ['end' => null],
            ['id' => $job->getId()]
        ) > 0;
    }

    /**
     * {@inheritdoc}
     */
    public function runStarted(Enlight_Components_Cron_Job $job): void
    {
        $id = (int) $job->getId();
        try {
            if (CronjobRuns::start($this->connection, $id)) {
                $this->trackedRuns[$id] = true;
            }
        } catch (Throwable) {
            // The note only helps to recognize a hanging run; the job runs without it as well
        }
    }

    /**
     * {@inheritdoc}
     */
    public function runEnded(Enlight_Components_Cron_Job $job): void
    {
        $id = (int) $job->getId();
        if (!isset($this->trackedRuns[$id])) {
            return;
        }
        unset($this->trackedRuns[$id]);
        try {
            CronjobRuns::finish($this->connection, $id);
        } catch (Throwable) {
            // e.g. connection lost during the job; the database has released the lock then
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getAllJobs()
    {
        $qb = $this->connection->createQueryBuilder();

        $qb->select('*')
            ->from($this->tableName, 'c');

        $ignoreActive = true;
        if (!$ignoreActive) {
            $qb->andWhere('c.active = true');
        }

        $rows = $qb->executeQuery()->fetchAllAssociative();

        $jobs = [];
        foreach ($rows as $row) {
            $row['data'] = unserialize($row['data'], ['allowed_classes' => false]);
            $jobs[$row['id']] = new Enlight_Components_Cron_Job($row);
        }

        return $jobs;
    }

    /**
     * {@inheritdoc}
     */
    public function getNextJob($force = false)
    {
        if ($force) {
            if (!$this->allJobsList) {
                $this->allJobsList = $this->getAllJobs();
            }

            return array_pop($this->allJobsList);
        }

        if (!$this->overdueJobsList) {
            $this->overdueJobsList = $this->getOverdueJobs();
        }

        while (($nextJob = array_pop($this->overdueJobsList)) !== null) {
            // Read again: a job before may have taken long, and the settings may have been changed meanwhile
            $current = $this->getJobIfStillOverdue($nextJob->getId());
            if ($current !== null) {
                return $current;
            }
        }

        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function getJobById($id)
    {
        return $this->getJobByColumn('id', $id);
    }

    /**
     * {@inheritdoc}
     */
    public function getJobByName($name)
    {
        return $this->getJobByColumn('name', $name);
    }

    /**
     * {@inheritdoc}
     */
    public function getJobByAction($action)
    {
        return $this->getJobByColumn('action', $action);
    }

    /**
     * {@inheritdoc}
     */
    public function createJob(Enlight_Components_Cron_Job $job)
    {
        $this->updateJob($job);
    }

    /**
     * {@inheritdoc}
     */
    public function deleteJob(Enlight_Components_Cron_Job $job)
    {
        $this->connection->delete(
            $this->tableName,
            ['id' => $job->getId()]
        );
    }

    /**
     * Internal helper method to grep data based on a given column name.
     *
     * @param string $column
     * @param string $value
     *
     * @return Enlight_Components_Cron_Job|null
     */
    private function getJobByColumn($column, $value)
    {
        $qb = $this->connection->createQueryBuilder();

        $field = 'c.' . $column;

        $qb->select('*')
            ->from($this->tableName, 'c')
            ->andWhere($field . '= :value')
            ->setParameter('value', $value);

        $row = $qb->executeQuery()->fetchAssociative();

        if (!$row) {
            return null;
        }

        $row['data'] = unserialize($row['data'], ['allowed_classes' => false]);

        return new Enlight_Components_Cron_Job($row);
    }

    /**
     * The job that has been waiting longest is the last one, as getNextJob() takes the jobs from the end. A run can end
     * early, e.g. because a job fails: with the newest first, such a job would keep the older ones waiting for ever.
     *
     * @return Enlight_Components_Cron_Job[]
     */
    private function getOverdueJobs()
    {
        try {
            CronjobRuns::releaseEnded($this->connection);
        } catch (Throwable) {
            // The other jobs run without it as well
        }

        $qb = $this->connection->createQueryBuilder();

        $qb->select('*')
            ->from($this->tableName, 'c')
            ->andWhere('c.active = 1')
            ->andWhere('c.end IS NOT NULL')
            ->orderBy('c.next', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->andWhere('c.next <= :dateNow')
            ->setParameter('dateNow', new DateTime(), 'datetime');

        $rows = $qb->executeQuery()->fetchAllAssociative();

        $overdueJobsList = [];
        foreach ($rows as $row) {
            $row['data'] = unserialize($row['data'], ['allowed_classes' => false]);
            $overdueJobsList[$row['id']] = new Enlight_Components_Cron_Job($row);
        }

        return $overdueJobsList;
    }

    /**
     * @param int|string $jobId
     */
    private function getJobIfStillOverdue($jobId): ?Enlight_Components_Cron_Job
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('*')
            ->from($this->tableName, 'c')
            ->andWhere('c.active = 1')
            ->andWhere('c.end IS NOT NULL')
            ->andWhere('c.id = :jobId')
            ->andWhere('c.next <= :dateNow')
            ->setParameter('jobId', $jobId)
            ->setParameter('dateNow', new DateTime(), 'datetime');
        $row = $qb->executeQuery()->fetchAssociative();
        if (!$row) {
            return null;
        }
        $row['data'] = unserialize($row['data'], ['allowed_classes' => false]);

        return new Enlight_Components_Cron_Job($row);
    }
}
