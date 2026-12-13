<?php

namespace App\Repository;

use App\Entity\Review;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Review>
 */
class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    /**
     * Note moyenne et nombre d'avis visibles (ni supprimes, ni suspendus) de chaque membre, en UNE requete.
     *
     * @param User[] $users
     *
     * @return array<int, array{avg: float, count: int}> indexe par id du membre (absent = aucun avis)
     */
    public function ratingsFor(array $users): array
    {
        if ($users === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.target) AS userId', 'AVG(r.rating) AS avg', 'COUNT(r.id) AS total')
            ->where('r.target IN (:users)')
            ->andWhere('r.deletedAt IS NULL')
            ->andWhere('r.suspendedAt IS NULL')
            ->setParameter('users', $users)
            ->groupBy('r.target')
            ->getQuery()
            ->getArrayResult();

        $ratings = [];
        foreach ($rows as $row) {
            $ratings[(int) $row['userId']] = ['avg' => round((float) $row['avg'], 1), 'count' => (int) $row['total']];
        }

        return $ratings;
    }

    /** @return array{avg: float, count: int}|null */
    public function ratingFor(User $user): ?array
    {
        return $this->ratingsFor([$user])[$user->getId()] ?? null;
    }

    /**
     * Derniers avis visibles recus par un membre.
     *
     * @return Review[]
     */
    public function findVisibleFor(User $user, int $limit): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('a')
            ->join('r.author', 'a')
            ->where('r.target = :user')
            ->andWhere('r.deletedAt IS NULL')
            ->andWhere('r.suspendedAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
