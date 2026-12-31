<?php
/**
 * Synthetic club data for the mock Golden Records API.
 *
 * Everything here is invented and generated from a fixed seed, so the same
 * seed always gives the same club. Records are shaped like the models in the
 * API's Swagger spec (https://api2.archery-records.net/swagger/docs/v2).
 *
 * Personal details (address, email, phone, notes...) are filled with obvious
 * fake values on purpose: the plugin must drop them, and they are easy to
 * spot if they ever show up on a page.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\MockApi;

// Inside WordPress (the demo add-on) or on the command line (tests, php -S) only.
if ( ! defined( 'ABSPATH' ) && 'cli' !== PHP_SAPI && 'cli-server' !== PHP_SAPI ) {
	exit;
}

final class Dataset {

	private const FIRST = array( 'Alex', 'Bea', 'Callum', 'Dina', 'Ellis', 'Fern', 'Gus', 'Hana', 'Ivo', 'Jess', 'Kit', 'Lena', 'Milo', 'Nell', 'Otto', 'Pia', 'Quin', 'Rosa', 'Seb', 'Tara', 'Ugo', 'Vera', 'Wes', 'Xena', 'Yuri', 'Zara' );
	private const LAST  = array( 'Ashdown', 'Birchley', 'Copperfield', 'Dunmore', 'Elmswood', 'Fletcher', 'Greystock', 'Hartwell', 'Ironside', 'Juniper', 'Kestrel', 'Larkspur', 'Merriweather', 'Nettlefold', 'Oakhurst', 'Pennywhistle', 'Quillfeather', 'Rowanberry', 'Stavely', 'Thistlewood' );

	/** @var int */
	private $rng;

	/** @var array<string, array<int, array<string, mixed>>> */
	private $data = array();

	/**
	 * @param int $seed    Change it for a different club.
	 * @param int $members Number of members (scores are about 30 per member).
	 */
	public function __construct( int $seed = 1, int $members = 40 ) {
		$this->rng = ( $seed & 0xffffffff ) ?: 0x9e3779b9;
		$this->build( max( 1, $members ) );
	}

	/**
	 * All records for a resource name such as "scores" or "rounds".
	 *
	 * @param string $name Resource name.
	 * @return array<int, array<string, mixed>>
	 */
	public function get( string $name ): array {
		return $this->data[ $name ] ?? array();
	}

	// ---------------------------------------------------------------------

	private function build( int $member_count ): void {
		$types = array(
			array( 'type_id' => 'ty-out', 'type' => 'Outdoor', 'type_archived' => false ),
			array( 'type_id' => 'ty-in', 'type' => 'Indoor', 'type_archived' => false ),
		);
		$type_name = array_column( $types, 'type', 'type_id' );

		$classes = array();
		foreach ( array( 'Recurve', 'Compound', 'Barebow', 'Longbow' ) as $i => $name ) {
			$classes[] = array( 'class_id' => 'cl-' . ( $i + 1 ), 'bow_class' => $name, 'class_archived' => false, 'locale' => 'en-GB', 'lookup' => $name );
		}

		$age_groups = array();
		$ag_defs    = array(
			array( 'Senior Men', 'Male', false, 18 ),
			array( 'Senior Women', 'Female', false, 18 ),
			array( '50+ Men', 'Male', false, 50 ),
			array( '50+ Women', 'Female', false, 50 ),
			array( 'Under 18 Men', 'Male', true, 18 ),
			array( 'Under 18 Women', 'Female', true, 18 ),
			array( 'Under 15 Men', 'Male', true, 15 ),
			array( 'Under 15 Women', 'Female', true, 15 ),
		);
		foreach ( $ag_defs as $i => $d ) {
			$age_groups[] = array( 'age_group_id' => 'ag-' . ( $i + 1 ), 'age_group' => $d[0], 'gender' => $d[1], 'junior' => $d[2], 'age' => $d[3], 'active' => true, 'age_group_archived' => false, 'locale' => 'en-GB', 'lookup' => $d[0] );
		}

		// name, max score, type, arrows, distances.
		$round_defs = array(
			array( 'WA 1440 (90m)', 1440, 'ty-out', 144, array( '90m', '70m', '50m', '30m' ) ),
			array( 'WA 70m', 720, 'ty-out', 72, array( '70m' ) ),
			array( 'York', 1296, 'ty-out', 144, array( '100yd', '80yd', '60yd' ) ),
			array( 'Hereford', 1296, 'ty-out', 144, array( '80yd', '60yd', '50yd' ) ),
			array( 'National', 828, 'ty-out', 72, array( '60yd', '50yd' ) ),
			array( 'Western', 864, 'ty-out', 96, array( '60yd', '50yd' ) ),
			array( 'Portsmouth', 600, 'ty-in', 60, array( '20yd' ) ),
			array( 'WA 18m', 600, 'ty-in', 60, array( '18m' ) ),
			array( 'Worcester', 300, 'ty-in', 60, array( '20yd' ) ),
			array( 'Bray I', 300, 'ty-in', 30, array( '20yd' ) ),
		);
		$rounds     = array();
		foreach ( $round_defs as $i => $d ) {
			$rounds[] = array( 'round_id' => 'rd-' . ( $i + 1 ), 'round' => $d[0], 'max_score' => $d[1], 'type_id' => $d[2], 'type' => $type_name[ $d[2] ], 'active' => true, 'round_archived' => false, 'locale' => 'en-GB', 'lookup' => $d[0] );
		}

		$seasons = array(
			array( 'season_id' => 'se-1', 'season' => '2024 Outdoor', 'start_date' => '2024-04-01T00:00:00', 'end_date' => '2024-09-30T00:00:00', 'type_id' => 'ty-out' ),
			array( 'season_id' => 'se-2', 'season' => '2024-25 Indoor', 'start_date' => '2024-10-01T00:00:00', 'end_date' => '2025-03-31T00:00:00', 'type_id' => 'ty-in' ),
			array( 'season_id' => 'se-3', 'season' => '2025 Outdoor', 'start_date' => '2025-04-01T00:00:00', 'end_date' => '2025-09-30T00:00:00', 'type_id' => 'ty-out' ),
			array( 'season_id' => 'se-4', 'season' => '2025-26 Indoor', 'start_date' => '2025-10-01T00:00:00', 'end_date' => '2026-03-31T00:00:00', 'type_id' => 'ty-in' ),
			array( 'season_id' => 'se-5', 'season' => '2026 Outdoor', 'start_date' => '2026-04-01T00:00:00', 'end_date' => '2026-09-30T00:00:00', 'type_id' => 'ty-out' ),
		);
		foreach ( $seasons as &$s ) {
			$s['type']            = $type_name[ $s['type_id'] ];
			$s['season_archived'] = false;
		}
		unset( $s );

		// Members.
		$members = array();
		$used    = array();
		for ( $i = 1; $i <= $member_count; $i++ ) {
			do {
				$name = self::FIRST[ $this->rand( 0, count( self::FIRST ) - 1 ) ] . ' ' . self::LAST[ $this->rand( 0, count( self::LAST ) - 1 ) ];
			} while ( isset( $used[ $name ] ) && count( $used ) < count( self::FIRST ) * count( self::LAST ) );
			$used[ $name ] = true;

			$ag     = $age_groups[ $this->pick_weighted( array( 30, 25, 15, 10, 6, 6, 4, 4 ) ) ];
			$class  = $classes[ $this->pick_weighted( array( 50, 25, 15, 10 ) ) ];
			$junior = $ag['junior'];
			$year   = $junior ? $this->rand( 2010, 2012 ) : ( 50 === $ag['age'] ? $this->rand( 1950, 1975 ) : $this->rand( 1976, 2007 ) );
			$id     = sprintf( 'mock-%04d-0000-4000-8000-%012d', $i, $i );

			$members[] = array(
				'member_id'        => $id,
				'name'             => $name,
				'address'          => $i . ' Mock Street, Fakeborough (MOCK PII: must not be stored)',
				'age_group'        => $ag['age_group'],
				'age_group_id'     => $ag['age_group_id'],
				'bow_class'        => $class['bow_class'],
				'class_id'         => $class['class_id'],
				'coachinglevel'    => 0 === $i % 9 ? 'Level 1 Coach' : '',
				// About one member in five has not given consent.
				'consent'          => 0 !== $this->rand( 0, 4 ),
				'date_of_birth'    => sprintf( '%04d-%02d-%02dT00:00:00', $year, $this->rand( 1, 12 ), $this->rand( 1, 28 ) ),
				'email'            => 'member' . $i . '@example.invalid',
				'emergencycontact' => 'MOCK PII contact ' . $i,
				'emergencyphone'   => '01632 960' . sprintf( '%03d', $i ),
				'grade_id'         => '',
				'joined'           => sprintf( '%04d-%02d-01T00:00:00', $this->rand( 2005, 2025 ), $this->rand( 1, 12 ) ),
				'junior'           => $junior,
				'member_archived'  => 0 === $i % 17,
				'membership_id'    => sprintf( 'MOCK%06d', $i ),
				'no_age_checks'    => false,
				'no_joined_checks' => false,
				'notes'            => 'MOCK PII note for member ' . $i,
				'phone'            => '07700 900' . sprintf( '%03d', $i ),
			);
		}

		// Scores: each member shoots their bow class, at a personal skill level.
		$scores  = array();
		$rec_no  = 0;
		$rnd_ids = array_column( $rounds, null, 'round_id' );
		$factor  = array( 'Recurve' => 1.0, 'Compound' => 1.12, 'Barebow' => 0.86, 'Longbow' => 0.62 );
		foreach ( $members as $m ) {
			$skill = $this->rand( 45, 85 ) / 100;
			if ( $m['junior'] ) {
				$skill *= 0.9;
			}
			$count = $this->rand( 22, 38 );
			for ( $n = 0; $n < $count; $n++ ) {
				$season = $seasons[ $this->rand( 0, count( $seasons ) - 1 ) ];
				$pool   = array_values(
					array_filter(
						$round_defs,
						function ( $d ) use ( $season ) {
							return $d[2] === $season['type_id'];
						}
					)
				);
				$d      = $pool[ $this->rand( 0, count( $pool ) - 1 ) ];
				$round  = null;
				foreach ( $rnd_ids as $r ) {
					if ( $r['round'] === $d[0] ) {
						$round = $r;
					}
				}
				$ratio = min( 0.99, $skill * $factor[ $m['bow_class'] ] * ( 1 + $this->rand( -8, 6 ) / 100 ) );
				$score = (int) round( $d[1] * $ratio );
				$hits  = min( $d[3], (int) round( $d[3] * min( 1, 0.55 + $ratio * 0.5 ) ) );
				$golds = (int) round( $hits * max( 0, $ratio - 0.35 ) );
				$xs    = (int) round( $golds * 0.4 );
				$date  = $this->date_in( $season['start_date'], $season['end_date'] );
				++$rec_no;

				$scores[] = array(
					'record_id'          => sprintf( 'sc-%05d', $rec_no ),
					'member_id'          => $m['member_id'],
					'member_archived'    => $m['member_archived'],
					'name'               => $m['name'],
					'bow_class'          => $m['bow_class'],
					'class_id'           => $m['class_id'],
					'class_archived'     => false,
					'age_group'          => $m['age_group'],
					'age_group_id'       => $m['age_group_id'],
					'age_group_archived' => false,
					'classification'     => '',
					'date_shot'          => $date,
					'distances'          => $this->distances( $d[4], 'ty-in' === $d[2], $score, $hits, $golds, $xs ),
					'golds'              => $golds,
					'handicap'           => max( 0, min( 150, (int) round( ( 1 - $ratio ) * 120 ) ) ),
					'hits'               => $hits,
					'location'           => 0 === $this->rand( 0, 5 ) ? 'County Championships' : 'Club field',
					'notes'              => 0 === $rec_no % 7 ? 'MOCK private note: must not be stored' : '',
					'qualifying'         => 0 !== $this->rand( 0, 4 ),
					'record_status'      => false,
					'round'              => $round['round'],
					'round_archived'     => false,
					'round_id'           => $round['round_id'],
					'score'              => $score,
					'scoresheets'        => 0 === $rec_no % 5 ? array( array( 'meta_id' => 'ss-' . $rec_no, 'record_id' => sprintf( 'sc-%05d', $rec_no ), 'member_id' => $m['member_id'], 'url' => 'https://example.invalid/scoresheets/' . $rec_no . '.jpg' ) ) : array(),
					'season'             => $season['season'],
					'season_archived'    => false,
					'season_id'          => $season['season_id'],
					'status'             => 0 === $this->rand( 0, 14 ) ? 'Pending' : 'Approved',
					'type_id'            => $round['type_id'],
					'user_1'             => '',
					'user_2'             => '',
					'Xs'                 => $xs,
				);
			}
		}
		usort(
			$scores,
			function ( $a, $b ) {
				return array( $b['date_shot'], $a['record_id'] ) <=> array( $a['date_shot'], $b['record_id'] );
			}
		);

		$approved = array_values(
			array_filter(
				$scores,
				function ( $s ) {
					return 'Approved' === $s['status'];
				}
			)
		);

		// Club records: best approved score per round, bow class and age group.
		$best = array();
		foreach ( $approved as $s ) {
			$k = $s['round_id'] . '|' . $s['class_id'] . '|' . $s['age_group_id'];
			if ( ! isset( $best[ $k ] ) || $s['score'] > $best[ $k ]['score'] || ( $s['score'] === $best[ $k ]['score'] && $s['date_shot'] < $best[ $k ]['date_shot'] ) ) {
				$best[ $k ] = $s;
			}
		}
		ksort( $best );
		$club_records = array();
		$cr           = 0;
		foreach ( $best as $s ) {
			++$cr;
			$club_records[] = array(
				'record_id'          => sprintf( 'cr-%04d', $cr ),
				'member_id'          => $s['member_id'],
				'member_archived'    => $s['member_archived'],
				'name'               => $s['name'],
				'round'              => $s['round'],
				'round_id'           => $s['round_id'],
				'round_archived'     => false,
				'bow_class'          => $s['bow_class'],
				'class_id'           => $s['class_id'],
				'class_archived'     => false,
				'age_group'          => $s['age_group'],
				'age_group_id'       => $s['age_group_id'],
				'age_group_archived' => false,
				'type_id'            => $s['type_id'],
				'date_shot'          => $s['date_shot'],
				'score'              => $s['score'],
				'hits'               => $s['hits'],
				'golds'              => $s['golds'],
				'tens'               => $s['Xs'],
				'location'           => $s['location'],
				'status'             => 'Approved',
				'updated'            => $s['date_shot'],
				'user_1'             => '',
				'user_2'             => '',
			);
		}

		// Personal bests: best approved score per archer, round and bow class,
		// ranked within round, bow class, age group and type.
		$pbs = array();
		foreach ( $approved as $s ) {
			$k = $s['member_id'] . '|' . $s['round_id'] . '|' . $s['class_id'];
			if ( ! isset( $pbs[ $k ] ) || $s['score'] > $pbs[ $k ]['score'] ) {
				$pbs[ $k ] = $s;
			}
		}
		$groups = array();
		foreach ( $pbs as $s ) {
			$groups[ $s['round'] . '|' . $s['bow_class'] . '|' . $s['age_group'] ][] = $s;
		}
		ksort( $groups );
		$personal_bests = array();
		$changes        = array( '', '', '', '+1', '-1', '+2', '0', 'new' );
		foreach ( $groups as $list ) {
			usort(
				$list,
				function ( $a, $b ) {
					return array( $b['score'], $a['date_shot'] ) <=> array( $a['score'], $b['date_shot'] );
				}
			);
			foreach ( $list as $pos => $s ) {
				$change           = $changes[ $this->rand( 0, count( $changes ) - 1 ) ];
				$personal_bests[] = array(
					'name'           => $s['name'],
					'round'          => $s['round'],
					'bow_class'      => $s['bow_class'],
					'age_group'      => $s['age_group'],
					'type'           => $type_name[ $s['type_id'] ],
					'rank'           => $pos + 1,
					'score'          => $s['score'],
					'hits'           => $s['hits'],
					'golds'          => $s['golds'],
					'tens_xs'        => $s['Xs'],
					'date_shot'      => $s['date_shot'],
					'status'         => 'Approved',
					'change_in_rank' => $change,
					'rank_change'    => $change,
				);
			}
		}

		// Handicaps and classifications: history, and the current one per archer and type.
		$handicaps       = array();
		$current_hc      = array();
		$classifications = array();
		$current_cl      = array();
		$out_names       = array( 'Archer 3rd Class', 'Archer 2nd Class', 'Archer 1st Class', 'Bowman 3rd Class', 'Bowman 2nd Class', 'Bowman 1st Class', 'Master Bowman' );
		$in_names        = array( 'Indoor Archer', 'Indoor Bowman', 'Indoor Master Bowman' );
		$hc_no           = 0;
		$cl_no           = 0;
		foreach ( $members as $m ) {
			foreach ( $types as $t ) {
				$mine = array_values(
					array_filter(
						$approved,
						function ( $s ) use ( $m, $t ) {
							return $s['member_id'] === $m['member_id'] && $s['type_id'] === $t['type_id'];
						}
					)
				);
				if ( ! $mine ) {
					continue;
				}
				foreach ( array_slice( array_reverse( $mine ), 0, 3 ) as $j => $s ) {
					++$hc_no;
					$row         = array(
						'handicap_id'     => sprintf( 'hc-%05d', $hc_no ),
						'member_id'       => $m['member_id'],
						'member_archived' => $m['member_archived'],
						'name'            => $m['name'],
						'bow_class'       => $m['bow_class'],
						'class_id'        => $m['class_id'],
						'class_archived'  => false,
						'type'            => $t['type'],
						'type_id'         => $t['type_id'],
						'season_id'       => $s['season_id'],
						'handicap'        => $s['handicap'],
						'achieved'        => $s['date_shot'],
						'updated'         => $s['date_shot'],
					);
					$handicaps[] = $row;
					$current_hc[ $m['member_id'] . $t['type_id'] ] = $row;
				}
				$best  = max( array_column( $mine, 'score' ) );
				$names = 'ty-out' === $t['type_id'] ? $out_names : $in_names;
				$level = min( count( $names ) - 1, (int) floor( ( $this->skill_of( $mine ) - 0.4 ) * count( $names ) * 1.8 ) );
				if ( $level < 0 || $best <= 0 ) {
					continue;
				}
				++$cl_no;
				$row                                            = array(
					'classification_id'  => sprintf( 'cf-%05d', $cl_no ),
					'member_id'          => $m['member_id'],
					'member_archived'    => $m['member_archived'],
					'name'               => $m['name'],
					'bow_class'          => $m['bow_class'],
					'class_id'           => $m['class_id'],
					'class_archived'     => false,
					'age_group'          => $m['age_group'],
					'age_group_id'       => $m['age_group_id'],
					'age_group_archived' => false,
					'classification'     => $names[ $level ],
					'type'               => $t['type'],
					'type_id'            => $t['type_id'],
					'season'             => end( $mine )['season'],
					'season_id'          => end( $mine )['season_id'],
					'achieved'           => end( $mine )['date_shot'],
					'updated'            => end( $mine )['date_shot'],
				);
				$classifications[]                              = $row;
				$current_cl[ $m['member_id'] . $t['type_id'] ] = $row;
			}
		}

		// Achievements: 252-style badges for some scores.
		$achievement_list = array(
			array( 'achievement_id' => 'ac-1', 'achievement' => '252 Badge (White)' ),
			array( 'achievement_id' => 'ac-2', 'achievement' => '252 Badge (Black)' ),
			array( 'achievement_id' => 'ac-3', 'achievement' => 'Rose Award (York)' ),
			array( 'achievement_id' => 'ac-4', 'achievement' => 'Club Championship Winner' ),
		);
		$achievements     = array();
		$ac_no            = 0;
		foreach ( $approved as $s ) {
			if ( 0 !== $this->rand( 0, 11 ) ) {
				continue;
			}
			$a = $achievement_list[ $this->rand( 0, count( $achievement_list ) - 1 ) ];
			++$ac_no;
			$achievements[] = array(
				'achievement_id'     => sprintf( 'av-%05d', $ac_no ),
				'achievement'        => $a['achievement'],
				'member_id'          => $s['member_id'],
				'member_archived'    => $s['member_archived'],
				'name'               => $s['name'],
				'bow_class'          => $s['bow_class'],
				'class_id'           => $s['class_id'],
				'class_archived'     => false,
				'age_group'          => $s['age_group'],
				'age_group_id'       => $s['age_group_id'],
				'age_group_archived' => false,
				'round'              => $s['round'],
				'round_id'           => $s['round_id'],
				'round_archived'     => false,
				'location'           => $s['location'],
				'achieved'           => $s['date_shot'],
			);
		}

		$scoresheets = array();
		foreach ( $scores as $s ) {
			foreach ( $s['scoresheets'] as $sheet ) {
				$scoresheets[] = $sheet;
			}
		}

		$this->data = array(
			'types'                   => $types,
			'classes'                 => $classes,
			'age_groups'              => $age_groups,
			'rounds'                  => $rounds,
			'seasons'                 => $seasons,
			'members'                 => $members,
			'scores'                  => $scores,
			'scoresheets'             => $scoresheets,
			'club_records'            => $club_records,
			'personal_bests'          => $personal_bests,
			'handicaps'               => $handicaps,
			'current_handicaps'       => array_values( $current_hc ),
			'classifications'         => $classifications,
			'current_classifications' => array_values( $current_cl ),
			'achievements'            => $achievements,
			'achievements_list'       => $achievement_list,
		);
	}

	/**
	 * Split a round's totals across its distances.
	 *
	 * @param string[] $distances Distance names.
	 * @return array<int, array<string, mixed>>
	 */
	private function distances( array $distances, bool $indoor, int $score, int $hits, int $golds, int $xs ): array {
		$n   = count( $distances );
		$out = array();
		foreach ( $distances as $i => $dist ) {
			$last  = $i === $n - 1;
			$out[] = array(
				'distance'  => $dist,
				'face'      => $indoor ? '40cm' : '122cm',
				'score'     => $last ? $score - (int) floor( $score / $n ) * ( $n - 1 ) : (int) floor( $score / $n ),
				'hits'      => $last ? $hits - (int) floor( $hits / $n ) * ( $n - 1 ) : (int) floor( $hits / $n ),
				'golds'     => $last ? $golds - (int) floor( $golds / $n ) * ( $n - 1 ) : (int) floor( $golds / $n ),
				'Xs'        => $last ? $xs - (int) floor( $xs / $n ) * ( $n - 1 ) : (int) floor( $xs / $n ),
				'arrows'    => 'MOCK arrows (equipment: must not be stored)',
				'bow'       => 'MOCK bow (equipment: must not be stored)',
				'sightmark' => '4.' . $i,
			);
		}
		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $scores One archer's scores.
	 */
	private function skill_of( array $scores ): float {
		$total = 0.0;
		foreach ( $scores as $s ) {
			$total += $s['handicap'];
		}
		return 1 - ( $total / count( $scores ) ) / 120;
	}

	private function date_in( string $start, string $end ): string {
		$a = strtotime( $start . 'Z' );
		$b = min( strtotime( $end . 'Z' ), strtotime( '2026-11-30T00:00:00Z' ) );
		$t = $a + $this->rand( 0, max( 0, (int) ( ( $b - $a ) / 86400 ) ) ) * 86400;
		return gmdate( 'Y-m-d\T00:00:00', $t );
	}

	/**
	 * @param int[] $weights Relative weights.
	 */
	private function pick_weighted( array $weights ): int {
		$r = $this->rand( 1, (int) array_sum( $weights ) );
		foreach ( $weights as $i => $w ) {
			$r -= $w;
			if ( $r <= 0 ) {
				return $i;
			}
		}
		return 0;
	}

	/**
	 * Small deterministic generator (xorshift32: the same sequence on every PHP version).
	 */
	private function rand( int $min, int $max ): int {
		$x         = $this->rng;
		$x        ^= ( $x << 13 ) & 0xffffffff;
		$x        ^= $x >> 17;
		$x        ^= ( $x << 5 ) & 0xffffffff;
		$this->rng = $x;
		return $min + $x % ( $max - $min + 1 );
	}
}
