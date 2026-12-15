using System;

namespace MarketRush.Logic
{
    /// <summary>How long a customer waits before leaving. Tick it with the frame time.</summary>
    public class Patience
    {
        public float Total { get; }
        public float Remaining { get; private set; }

        public Patience(float seconds)
        {
            if (seconds <= 0) throw new ArgumentOutOfRangeException(nameof(seconds));
            Total = seconds;
            Remaining = seconds;
        }

        public void Tick(float deltaSeconds)
        {
            if (deltaSeconds < 0) return;
            Remaining = Math.Max(0f, Remaining - deltaSeconds);
        }

        public bool IsExpired => Remaining <= 0f;

        /// <summary>1 when the customer just arrived, 0 when they leave. Drives the patience bar.</summary>
        public float Fraction => Remaining / Total;
    }
}
