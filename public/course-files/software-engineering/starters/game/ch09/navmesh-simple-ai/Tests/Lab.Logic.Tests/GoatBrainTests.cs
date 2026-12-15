using System;
using Lab.Logic;
using NUnit.Framework;

namespace Lab.Logic.Tests
{
    // Self-check tests for the goat's rules. Do not change them: change GoatBrain.cs until they pass.
    public class GoatBrainTests
    {
        private static GoatBrain NewGoat() => new GoatBrain(6f, 10f);

        [Test]
        public void StartsOnPatrol() => Assert.AreEqual(GoatState.Patrol, NewGoat().State);

        [Test]
        public void KeepsPatrollingWhileThePlayerIsFar()
        {
            var goat = NewGoat();
            Assert.AreEqual(GoatState.Patrol, goat.Think(20f, false));
            Assert.AreEqual(GoatState.Patrol, goat.Think(6.5f, false));
        }

        [TestCase(6f)]
        [TestCase(2f)]
        public void ChasesWhenThePlayerComesWithinSeeDistance(float distance)
        {
            var goat = NewGoat();
            Assert.AreEqual(GoatState.Chase, goat.Think(distance, false), "TODO 1: a player at SeeDistance or closer should start a chase.");
        }

        [Test]
        public void KeepsChasingBetweenSeeAndLoseDistance()
        {
            var goat = NewGoat();
            goat.Think(5f, false);
            Assert.AreEqual(GoatState.Chase, goat.State, "TODO 1 first: the goat never started chasing.");
            Assert.AreEqual(GoatState.Chase, goat.Think(8f, false), "TODO 2: between 6 m and 10 m a chasing goat keeps chasing. This gap stops it flickering.");
            Assert.AreEqual(GoatState.Chase, goat.Think(10f, false), "TODO 2: at exactly LoseDistance it still chases.");
        }

        [Test]
        public void GivesUpWhenThePlayerIsBeyondLoseDistance()
        {
            var goat = NewGoat();
            goat.Think(5f, false);
            Assert.AreEqual(GoatState.Return, goat.Think(10.5f, false), "TODO 2: further than LoseDistance, the goat gives up and returns to its route.");
        }

        [Test]
        public void ReturningGoatChasesAgainIfThePlayerComesBack()
        {
            var goat = NewGoat();
            goat.Think(5f, false);
            goat.Think(12f, false);
            Assert.AreEqual(GoatState.Return, goat.State, "TODO 1 and 2 first: the goat should be returning now.");
            Assert.AreEqual(GoatState.Chase, goat.Think(4f, false), "TODO 3: a returning goat that sees the player chases again.");
        }

        [Test]
        public void ReturningGoatPatrolsAgainOnceBackOnItsRoute()
        {
            var goat = NewGoat();
            goat.Think(5f, false);
            goat.Think(12f, false);
            Assert.AreEqual(GoatState.Return, goat.State, "TODO 1 and 2 first: the goat should be returning now.");
            Assert.AreEqual(GoatState.Return, goat.Think(12f, false), "TODO 3: not back on the route yet, so it keeps returning.");
            Assert.AreEqual(GoatState.Patrol, goat.Think(12f, true), "TODO 3: back on the route, it patrols again.");
        }

        [Test]
        public void ChangedIsRaisedOncePerRealChange()
        {
            var goat = NewGoat();
            int calls = 0;
            GoatState from = GoatState.Return, to = GoatState.Return;
            goat.Changed += (f, t) => { calls++; from = f; to = t; };

            goat.Think(20f, false); // no change
            goat.Think(3f, false);  // Patrol -> Chase
            goat.Think(3f, false);  // no change

            Assert.AreEqual(1, calls, "TODO 4: raise Changed only when the state really changes.");
            Assert.AreEqual(GoatState.Patrol, from);
            Assert.AreEqual(GoatState.Chase, to);
        }

        [Test]
        public void LoseDistanceMustBeBiggerThanSeeDistance()
        {
            Assert.Throws<ArgumentException>(() => new GoatBrain(6f, 6f));
            Assert.Throws<ArgumentOutOfRangeException>(() => NewGoat().Think(-1f, false));
        }

        [TestCase(0, 3, 1)]
        [TestCase(1, 3, 2)]
        [TestCase(2, 3, 0)]
        [TestCase(0, 1, 0)]
        public void WaypointsLoop(int current, int count, int expected)
        {
            Assert.AreEqual(expected, GoatBrain.NextWaypoint(current, count), "TODO 5: waypoints go 0, 1, 2, then back to 0.");
        }

        [Test]
        public void ARouteNeedsAtLeastOneWaypoint()
        {
            Assert.Throws<ArgumentOutOfRangeException>(() => GoatBrain.NextWaypoint(0, 0), "TODO 5: an empty route is a mistake in the scene: throw.");
            Assert.Throws<ArgumentOutOfRangeException>(() => GoatBrain.NextWaypoint(3, 3), "TODO 5: index 3 does not exist on a 3-waypoint route.");
        }
    }
}
