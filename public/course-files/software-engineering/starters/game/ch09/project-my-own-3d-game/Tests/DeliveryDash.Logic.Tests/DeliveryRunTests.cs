using System;
using DeliveryDash.Logic;
using NUnit.Framework;

namespace DeliveryDash.Logic.Tests
{
    // Self-check tests for Delivery Dash. Do not change them: change DeliveryRun.cs until they pass.
    // Prices are real Nkwen Traders prices: Rice 50kg 36,005 FCFA, Palm Oil 5L 6,600 FCFA, Sugar 1kg 760 FCFA.
    public class DeliveryRunTests
    {
        [Test]
        public void StartsRidingWithTheFullClock()
        {
            var run = new DeliveryRun();
            Assert.AreEqual(RunState.Riding, run.State);
            Assert.AreEqual(DeliveryRun.StartSeconds, run.TimeLeft);
            Assert.IsFalse(run.IsCarrying);
        }

        [Test]
        public void TheClockRunsDown()
        {
            var run = new DeliveryRun();
            run.Tick(0.5f);
            run.Tick(0.25f);
            Assert.AreEqual(89.25f, run.TimeLeft, 0.0001f, "TODO 1: Tick takes deltaSeconds off TimeLeft.");
        }

        [Test]
        public void NegativeTicksAreIgnored()
        {
            var run = new DeliveryRun();
            run.Tick(-3f);
            Assert.AreEqual(DeliveryRun.StartSeconds, run.TimeLeft);
        }

        [Test]
        public void RunningOutOfTimeLosesOnceAndNeverGoesNegative()
        {
            var run = new DeliveryRun();
            int ended = 0;
            run.Ended += result => ended++;
            run.Tick(200f);
            run.Tick(1f);
            Assert.AreEqual(0f, run.TimeLeft, "TODO 1: the clock stops at 0.");
            Assert.AreEqual(RunState.Lost, run.State, "TODO 1: no time left means the run is lost.");
            Assert.AreEqual(1, ended, "TODO 1: Ended is raised once, not every frame after.");
        }

        [Test]
        public void PickUpFillsEmptyHandsOnly()
        {
            var run = new DeliveryRun();
            Assert.IsTrue(run.PickUp(36005), "TODO 2: empty hands can pick up an order.");
            Assert.IsTrue(run.IsCarrying);
            Assert.IsFalse(run.PickUp(760), "TODO 2: one order at a time.");
            Assert.AreEqual(36005, run.CarriedValueFcfa, "TODO 2: the second pick-up must not replace the first order.");
        }

        [Test]
        public void AnOrderMustBeWorthSomething() => Assert.Throws<ArgumentOutOfRangeException>(() => new DeliveryRun().PickUp(0), "TODO 2: throw for an order worth 0 FCFA.");

        [Test]
        public void DeliveringWithEmptyHandsDoesNothing()
        {
            var run = new DeliveryRun();
            Assert.IsFalse(run.Deliver());
            Assert.AreEqual(0, run.Delivered);
            Assert.AreEqual(0, run.TakingsFcfa);
        }

        [Test]
        public void DeliveringEarnsTheOrderAndBonusTime()
        {
            var run = new DeliveryRun();
            run.Tick(10f);
            run.PickUp(6600);
            Assert.IsTrue(run.Deliver(), "TODO 3: a carried order can be delivered.");
            Assert.AreEqual(6600, run.TakingsFcfa, "TODO 3: takings go up by the order's value.");
            Assert.AreEqual(1, run.Delivered);
            Assert.IsFalse(run.IsCarrying, "TODO 3: hands are empty after delivering.");
            Assert.AreEqual(80f + DeliveryRun.BonusSeconds, run.TimeLeft, 0.0001f, "TODO 3: each delivery adds BonusSeconds.");
        }

        [Test]
        public void TheTargetDeliveryWinsTheRun()
        {
            var run = new DeliveryRun();
            RunState? result = null;
            run.Ended += r => result = r;
            for (int i = 0; i < DeliveryRun.TargetDeliveries; i++)
            {
                run.PickUp(760);
                run.Deliver();
            }
            Assert.AreEqual(RunState.Won, run.State, "TODO 3: reaching TargetDeliveries wins.");
            Assert.AreEqual(RunState.Won, result, "TODO 3: Ended is raised with Won.");
            Assert.AreEqual(5 * 760, run.TakingsFcfa);
        }

        [Test]
        public void NothingChangesAfterTheRunEnds()
        {
            var run = new DeliveryRun();
            run.Tick(500f);
            Assert.AreEqual(RunState.Lost, run.State, "TODO 1 first.");
            Assert.IsFalse(run.PickUp(410), "TODO 2: no pick-ups after the run ends.");
            run.Crash();
            Assert.AreEqual(0f, run.TimeLeft);
        }

        [Test]
        public void ACrashCostsTimeButNotTheOrder()
        {
            var run = new DeliveryRun();
            run.PickUp(36005);
            run.Crash();
            Assert.AreEqual(DeliveryRun.StartSeconds - DeliveryRun.CrashPenaltySeconds, run.TimeLeft, 0.0001f, "TODO 4: a crash takes CrashPenaltySeconds.");
            Assert.IsTrue(run.IsCarrying, "TODO 4: the order is not lost in a crash.");
        }

        [Test]
        public void ACrashThatEmptiesTheClockLoses()
        {
            var run = new DeliveryRun();
            run.Tick(87f);
            run.Crash();
            Assert.AreEqual(0f, run.TimeLeft, "TODO 4: never below 0.");
            Assert.AreEqual(RunState.Lost, run.State, "TODO 4: a crash with 3 s left ends the run.");
        }

        [TestCase(0f, 3)]
        [TestCase(100f, 3)]
        [TestCase(110f, 2)]
        [TestCase(115f, 2)]
        [TestCase(120f, 1)]
        public void StarsDependOnTimeLeft(float secondsUsed, int expectedStars)
        {
            // Four deliveries add 4 x 8 = 32 s, the clock runs for secondsUsed, then the fifth adds 8 s more.
            // So 90 + 40 - secondsUsed is left when the run is won.
            var run = new DeliveryRun();
            for (int i = 0; i < DeliveryRun.TargetDeliveries - 1; i++)
            {
                run.PickUp(410);
                run.Deliver();
            }
            run.Tick(secondsUsed);
            run.PickUp(410);
            run.Deliver();
            Assert.AreEqual(RunState.Won, run.State, "TODO 1 and 3 first: this run should be won.");
            Assert.AreEqual(expectedStars, run.Stars(), "TODO 5: 30 s or more left = 3 stars, 15 s or more = 2, otherwise 1.");
        }

        [Test]
        public void NoStarsUnlessWon() => Assert.AreEqual(0, new DeliveryRun().Stars());
    }
}
