using System;

namespace Lab.Logic
{
    public enum GoatState { Patrol, Chase, Return }

    /// <summary>
    /// Decides what the market goat does next. Plain C#: no UnityEngine code here.
    /// The GoatAgent MonoBehaviour measures the distance and moves the NavMeshAgent.
    /// </summary>
    public class GoatBrain
    {
        public float SeeDistance { get; }
        public float LoseDistance { get; }
        public GoatState State { get; private set; } = GoatState.Patrol;

        /// <summary>Raised with (from, to) after every change of state.</summary>
        public event Action<GoatState, GoatState> Changed;

        public GoatBrain(float seeDistance, float loseDistance)
        {
            if (seeDistance <= 0f) throw new ArgumentOutOfRangeException(nameof(seeDistance), "See distance must be more than 0.");
            if (loseDistance <= seeDistance) throw new ArgumentException("Lose distance must be bigger than see distance, or the goat flickers between states.", nameof(loseDistance));
            SeeDistance = seeDistance;
            LoseDistance = loseDistance;
        }

        /// <summary>
        /// Call once per frame (or a few times a second).
        /// distanceToPlayer is in metres. backOnRoute is true when the goat has reached its patrol route again.
        /// </summary>
        public GoatState Think(float distanceToPlayer, bool backOnRoute)
        {
            if (distanceToPlayer < 0f) throw new ArgumentOutOfRangeException(nameof(distanceToPlayer));

            GoatState next = State;

            // TODO 1: Patrol -> Chase when the player is at SeeDistance or closer.
            // TODO 2: Chase -> Return only when the player is further than LoseDistance (not SeeDistance: read the lesson).
            // TODO 3: Return -> Chase if the player comes within SeeDistance again;
            //         otherwise Return -> Patrol once backOnRoute is true.
            //         Tip: a switch on State keeps the three cases apart.

            // TODO 4: if next is different from State, remember the old state, change State,
            //         and raise Changed with (old state, new state). Only raise it when something changed.

            return State;
        }

        /// <summary>The waypoint after `current` on a loop of `count` waypoints: 0, 1, 2, 0, 1, 2...</summary>
        public static int NextWaypoint(int current, int count)
        {
            // TODO 5: return the next index on the loop, going back to 0 after the last one.
            //         Throw ArgumentOutOfRangeException when count is less than 1,
            //         or when current is not a valid index (below 0, or count or more).
            return current;
        }
    }
}
