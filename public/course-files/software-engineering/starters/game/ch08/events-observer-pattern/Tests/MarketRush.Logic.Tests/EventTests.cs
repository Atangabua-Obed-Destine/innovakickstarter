using System;
using MarketRush.Logic;
using NUnit.Framework;

namespace MarketRush.Logic.Tests
{
    // GameStateMachine.Changed is a C# event, like DayController.SaleMade.
    // Events are plain C#, so you can test them without Unity.
    public class EventTests
    {
        [Test]
        public void EveryListenerHearsEachChange()
        {
            var states = new GameStateMachine();
            int hudHeard = 0;
            int soundHeard = 0;
            states.Changed += (from, to) => hudHeard++;     // one listener
            states.Changed += (from, to) => soundHeard++;   // another listener, same event

            states.TryChange(GameState.Playing);
            states.TryChange(GameState.Paused);

            Assert.AreEqual(2, hudHeard);
            Assert.AreEqual(2, soundHeard);
        }

        // Your tests. Delete the Ignore part and write the body.
        // A refused move (for example Menu -> Paused) must not wake any listener.
        [Test, Ignore("TODO 1: write this test")]
        public void ARefusedMoveRaisesNothing()
        {
        }

        // After -= a listener must hear nothing more.
        // Hint: you can only remove what you can name, so keep the listener in a variable first:
        //       Action<GameState, GameState> listener = (from, to) => heard++;
        [Test, Ignore("TODO 2: write this test")]
        public void AnUnsubscribedListenerHearsNothing()
        {
        }
    }
}
