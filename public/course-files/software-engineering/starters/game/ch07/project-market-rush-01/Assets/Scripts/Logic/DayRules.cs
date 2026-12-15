using System;

namespace MarketRush.Logic
{
    /// <summary>Difficulty and scoring for one market day.</summary>
    public static class DayRules
    {
        public const int StartingHearts = 3;

        /// <summary>Seconds between customers: 6 on day 1, 0.75 s faster each day, never under 1.5.</summary>
        public static float SpawnInterval(int day)
        {
            if (day < 1) throw new ArgumentOutOfRangeException(nameof(day));
            return Math.Max(1.5f, 6f - 0.75f * (day - 1));
        }

        /// <summary>Takings target for a day: 5,000 FCFA on day 1, plus 2,500 per extra day.</summary>
        public static int Target(int day)
        {
            if (day < 1) throw new ArgumentOutOfRangeException(nameof(day));
            return 5000 + 2500 * (day - 1);
        }

        /// <summary>0 stars below the target; 1 at the target; 2 at 1.5x; 3 at 2x and no customer lost.</summary>
        public static int Stars(int earned, int target, int customersLost)
        {
            if (target <= 0) throw new ArgumentOutOfRangeException(nameof(target));
            if (earned < target) return 0;
            if (earned >= 2 * target && customersLost == 0) return 3;
            return earned * 2 >= target * 3 ? 2 : 1;
        }
    }
}
