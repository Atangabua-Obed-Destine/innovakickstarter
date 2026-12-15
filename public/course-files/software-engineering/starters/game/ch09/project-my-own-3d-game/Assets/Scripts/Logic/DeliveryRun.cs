using System;

namespace DeliveryDash.Logic
{
    public enum RunState { Riding, Won, Lost }

    /// <summary>
    /// The rules of one Delivery Dash run. Plain C#: no UnityEngine code here.
    /// MonoBehaviours call Tick, PickUp, Deliver and Crash, and read the properties for the HUD.
    /// Making your own game instead? Keep this file as a model, then write your own rules class next to it.
    /// </summary>
    public class DeliveryRun
    {
        public const float StartSeconds = 90f;
        public const float BonusSeconds = 8f;
        public const float CrashPenaltySeconds = 5f;
        public const int TargetDeliveries = 5;

        public RunState State { get; private set; } = RunState.Riding;
        public float TimeLeft { get; private set; } = StartSeconds;
        public int Delivered { get; private set; }
        public int TakingsFcfa { get; private set; }
        public int CarriedValueFcfa { get; private set; }
        public bool IsCarrying => CarriedValueFcfa > 0;

        /// <summary>Raised once, with Won or Lost, when the run ends.</summary>
        public event Action<RunState> Ended;

        public void Tick(float deltaSeconds)
        {
            // TODO 1: only while Riding, and only for a positive deltaSeconds:
            //         take deltaSeconds off TimeLeft, never going below 0.
            //         When TimeLeft reaches 0, the run ends as Lost (use End).
        }

        /// <summary>Takes an order at the shop. False (and nothing changes) if already carrying one or the run is over.</summary>
        public bool PickUp(int orderValueFcfa)
        {
            // TODO 2: an order worth 0 or less is a bug in the scene: throw ArgumentOutOfRangeException.
            //         Refuse (return false) when the run is over or the rider already carries an order.
            //         Otherwise remember the order's value and return true.
            return false;
        }

        /// <summary>Hands the order to the customer: takings, a delivery and bonus time. False if there is nothing to deliver.</summary>
        public bool Deliver()
        {
            // TODO 3: refuse when the run is over or the rider carries nothing.
            //         Otherwise: add the order's value to the takings, empty the rider's hands,
            //         count one more delivery and add BonusSeconds.
            //         Reaching TargetDeliveries ends the run as Won.
            return false;
        }

        /// <summary>Traffic hit the tricycle: lose some time. The order is not lost.</summary>
        public void Crash()
        {
            // TODO 4: while Riding, take CrashPenaltySeconds off TimeLeft (never below 0).
            //         A crash that empties the clock ends the run as Lost.
        }

        /// <summary>0 unless won; then 3 stars with 30 s or more left, 2 with 15 s or more, otherwise 1.</summary>
        public int Stars()
        {
            // TODO 5: follow the summary above.
            return 0;
        }

        private void End(RunState result)
        {
            State = result;
            Ended?.Invoke(result);
        }
    }
}
