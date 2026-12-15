# Animator plan

Plan on paper first. An Animator Controller is a state machine, like the GameStateMachine in Market Rush 1.0:
states, the moves allowed between them, and the condition for each move.

## 1. The kiosk shutter (Bool parameter `IsOpen`)

| State | Clip | Loops? |
|---|---|---|
| Closed (default) | | |
| | | |
| | | |

| From | To | Condition | Has Exit Time? | Duration |
|---|---|---|---|---|
| Closed | | | | |
| | | | | |
| | | | | |

## 2. The character (Float parameter `Speed`, in metres per second)

| State | Clip from the Mini Characters model | Loops? |
|---|---|---|
| Idle (default) | | |
| | | |

| From | To | Condition | Has Exit Time? | Duration |
|---|---|---|---|---|
| | | | | |
| | | | | |

## 3. Questions

1. Why is `IsOpen` a Bool and not a Trigger? When would a Trigger be the better choice?
   - Answer:
2. What did you see when Has Exit Time was ON for Idle -> Walk? Why?
   - Answer:
3. Which number did you choose for the Speed threshold, and why that number?
   - Answer:
