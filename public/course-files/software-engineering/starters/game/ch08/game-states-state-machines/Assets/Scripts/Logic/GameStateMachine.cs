using System;

namespace MarketRush.Logic
{
    /// <summary>The four screens of Market Rush. The game is always in exactly one of them.</summary>
    public enum GameState { Menu, Playing, Paused, DayOver }

    /// <summary>Which screen the game is on, and which moves between them are allowed.
    /// Plain C#: no UnityEngine here, so it can be checked outside Unity.</summary>
    public class GameStateMachine
    {
        /// <summary>The state right now. Every new machine starts on the menu.</summary>
        public GameState Current { get; private set; } = GameState.Menu;

        /// <summary>Raised with (from, to) after every successful change.</summary>
        public event Action<GameState, GameState> Changed;

        /// <summary>True when the game may go straight from one state to the other.
        /// Use the arrows of the state diagram in the lesson.</summary>
        public static bool CanMove(GameState from, GameState to)
        {
            // TODO 1: use a switch on 'from' with one case per state.
            //         Return true only for the arrows on the diagram. Everything else is false,
            //         including "moving" to the state you are already in.
            throw new NotImplementedException("TODO 1 (CanMove)");
        }

        /// <summary>Moves to a new state if the move is allowed and returns true.
        /// Returns false, and changes nothing, if it is not allowed.</summary>
        public bool TryChange(GameState to)
        {
            // TODO 2: 1) if CanMove says no, return false (do not raise Changed).
            //         2) remember where you came from, 3) set Current,
            //         4) raise Changed with (from, to) - remember ?.Invoke, 5) return true.
            throw new NotImplementedException("TODO 2 (TryChange)");
        }
    }
}
