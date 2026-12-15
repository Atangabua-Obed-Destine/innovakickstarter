using MarketRush.Logic;
using NUnit.Framework;

// Tests for the rules you already have: Money, Patience and DayRules (library code from Chapter 7),
// StockRules (the Chapter 1 restock rule, in C#) and GameStateMachine (your Game States lesson).
// They should pass as soon as the project builds. Do not change them.
namespace MarketRush.Logic.Tests
{
    public class MoneyTests
    {
        [TestCase(36005, "36,005 FCFA")]
        [TestCase(100, "100 FCFA")]
        [TestCase(0, "0 FCFA")]
        [TestCase(1250000, "1,250,000 FCFA")]
        [TestCase(-1200, "-1,200 FCFA")]
        public void FormatsWholeFcfa(int amount, string expected) => Assert.AreEqual(expected, Money.FormatFcfa(amount));
    }

    public class StockRulesTests
    {
        [TestCase(0, 10, StockStatus.Restock)]
        [TestCase(10, 10, StockStatus.Restock)]
        [TestCase(11, 10, StockStatus.Low)]
        [TestCase(20, 10, StockStatus.Low)]
        [TestCase(21, 10, StockStatus.Ok)]
        public void MatchesTheChapterOneRule(int qty, int reorder, StockStatus expected) => Assert.AreEqual(expected, StockRules.StatusFor(qty, reorder));
    }

    public class PatienceTests
    {
        [Test]
        public void RunsOutAndNeverGoesNegative()
        {
            var p = new Patience(10f);
            p.Tick(4f);
            Assert.AreEqual(0.6f, p.Fraction, 0.0001f);
            Assert.IsFalse(p.IsExpired);
            p.Tick(20f);
            Assert.AreEqual(0f, p.Remaining);
            Assert.IsTrue(p.IsExpired);
        }

        [Test]
        public void NegativeTicksAreIgnored()
        {
            var p = new Patience(5f);
            p.Tick(-3f);
            Assert.AreEqual(5f, p.Remaining);
        }
    }

    public class DayRulesTests
    {
        [TestCase(1, 6f)]
        [TestCase(2, 5.25f)]
        [TestCase(7, 1.5f)]
        [TestCase(30, 1.5f)]
        public void SpawnsGetFasterButNotTooFast(int day, float expected) => Assert.AreEqual(expected, DayRules.SpawnInterval(day), 0.0001f);

        [TestCase(1, 5000)]
        [TestCase(3, 10000)]
        public void TargetGrowsEachDay(int day, int expected) => Assert.AreEqual(expected, DayRules.Target(day));

        [TestCase(4999, 5000, 0, 0)]
        [TestCase(5000, 5000, 2, 1)]
        [TestCase(7500, 5000, 1, 2)]
        [TestCase(10000, 5000, 1, 2)]
        [TestCase(10000, 5000, 0, 3)]
        public void Stars(int earned, int target, int lost, int expected) => Assert.AreEqual(expected, DayRules.Stars(earned, target, lost));
    }

    public class GameStateMachineTests
    {
        [Test]
        public void StartsOnTheMenu() => Assert.AreEqual(GameState.Menu, new GameStateMachine().Current);

        [Test]
        public void AllowedMovesRaiseChanged()
        {
            var sm = new GameStateMachine();
            GameState from = GameState.DayOver, to = GameState.DayOver;
            sm.Changed += (f, t) => { from = f; to = t; };
            Assert.IsTrue(sm.TryChange(GameState.Playing));
            Assert.AreEqual(GameState.Menu, from);
            Assert.AreEqual(GameState.Playing, to);
        }

        [Test]
        public void CannotPauseFromTheMenu()
        {
            var sm = new GameStateMachine();
            Assert.IsFalse(sm.TryChange(GameState.Paused));
            Assert.AreEqual(GameState.Menu, sm.Current);
        }
    }
}
